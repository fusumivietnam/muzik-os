<?php

namespace Tests\Feature\Catalog;

use App\Models\Artist;
use App\Models\CatalogMutationEvent;
use App\Models\CatalogRevision;
use App\Models\ClaimVerification;
use App\Models\Evidence;
use App\Models\Recording;
use App\Models\RelationshipClaim;
use App\Models\Release;
use App\Models\Source;
use App\Models\User;
use App\Services\Catalog\CatalogConflict;
use App\Services\Catalog\CatalogMutationService;
use App\Services\Catalog\PublicationService;
use Closure;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CatalogAdministrationTest extends TestCase
{
    use RefreshDatabase;

    private function mutations(): CatalogMutationService
    {
        return app(CatalogMutationService::class);
    }

    private function publication(): PublicationService
    {
        return app(PublicationService::class);
    }

    private function actor(string $role = 'owner'): User
    {
        return User::factory()->create(['catalog_role' => $role]);
    }

    private function blocked(Closure $operation, string $exception): void
    {
        try {
            DB::transaction($operation);
            $this->fail('Expected rejection.');
        } catch (\Throwable $error) {
            $this->assertInstanceOf($exception, $error);
        }
    }

    private function source(User $owner): Source
    {
        $source = Source::factory()->create();
        foreach (['reference_metadata', 'factual_extraction'] as $scope) {
            $this->publication()->recordRights($owner, $source, $scope, 'allowed', 'Synthetic test decision', 'Test only');
        }

        return $source;
    }

    private function nameVerification(User $owner, Artist|Release|Recording $entity, Source $source, string $value): int
    {
        $m = $this->mutations();
        $claim = $m->addMetadataClaim($owner, $entity, $m->sequence($entity), $entity instanceof Artist ? 'display_name' : 'title', $value, 'Synthetic assertion');
        $m->addEvidence($owner, $entity, $m->sequence($entity), $claim, $source, 'Synthetic entry', 'supports', 'Synthetic evidence');

        return $this->publication()->verify($owner, $claim, 'accepted', 'Synthetic review')->id;
    }

    private function relationshipVerification(User $owner, Artist|Release|Recording $entity, Source $source, RelationshipClaim $claim): int
    {
        $m = $this->mutations();
        $m->addEvidence($owner, $entity, $m->sequence($entity), $claim, $source, 'Synthetic relationship', 'supports', 'Synthetic evidence');

        return $this->publication()->verify($owner, $claim, 'accepted', 'Synthetic review')->id;
    }

    private function publish(User $owner, CatalogRevision $revision, ?int $active = null): void
    {
        $p = $this->publication();
        $p->transition($owner, $revision, 'submitted', 'Synthetic submit', 0);
        $p->transition($owner, $revision, 'accepted', 'Synthetic acceptance', 1);
        $p->transition($owner, $revision, 'published', 'Synthetic publish', 2, $active);
    }

    public function test_adm_01_mutations_require_fresh_authorized_actor(): void
    {
        $m = $this->mutations();
        $ordinary = User::factory()->create();
        $unverified = User::factory()->unverified()->create(['catalog_role' => 'owner']);
        foreach ([$ordinary, $unverified, $this->actor('reviewer'), $this->actor('publisher')] as $actor) {
            $this->blocked(fn () => $m->create($actor, 'artists', ['display_name' => 'Synthetic artist'], 'Test'), AuthorizationException::class);
        }
        $editor = $this->actor('editor');
        $artist = $m->create($editor, 'artists', ['display_name' => 'Synthetic artist'], 'Test');
        $this->assertInstanceOf(Artist::class, $artist);
        $editor->forceFill(['catalog_role' => null])->save();
        $this->blocked(fn () => $m->update($editor, $artist, 1, ['display_name' => 'Changed'], 'Test'), AuthorizationException::class);
        $this->assertSame(1, $m->sequence($artist));
    }

    public function test_adm_02_audited_metadata_mutations_preserve_identity(): void
    {
        $m = $this->mutations();
        $owner = $this->actor();
        $a = $m->create($owner, 'artists', ['display_name' => 'Synthetic same name'], 'Create one');
        $b = $m->create($owner, 'artists', ['display_name' => 'Synthetic same name'], 'Create two');
        $this->assertNotSame($a->id, $b->id);
        $this->assertSame(0, $a->metadataClaims()->count());
        $m->update($owner, $a, 1, ['display_name' => 'Synthetic revised'], 'Correct spelling');
        $event = CatalogMutationEvent::query()->where('artist_id', $a->id)->where('sequence', 2)->firstOrFail();
        $this->assertSame($owner->id, $event->actor_id);
        $this->assertSame('Correct spelling', $event->reason);
        $this->assertSame('Synthetic same name', $event->before_snapshot['metadata']['display_name']);
        $this->assertSame('Synthetic revised', $event->after_snapshot['metadata']['display_name']);
        $this->blocked(fn () => $event->update(['reason' => 'Tamper']), QueryException::class);
        $this->blocked(fn () => $m->update($owner, $a, 1, ['display_name' => 'Stale'], 'Test'), CatalogConflict::class);
        $this->blocked(fn () => $m->update($owner, $a, 2, ['catalog_role' => 'owner'], 'Test'), ValidationException::class);
        $release = $m->create($owner, 'releases', ['title' => 'Synthetic release', 'release_year' => 2024], 'Test');
        $this->assertInstanceOf(Release::class, $release);
        $this->assertNull($release->release_day);
        $this->blocked(fn () => $m->update($owner, $release, 1, ['release_month' => 2, 'release_day' => 30], 'Test'), ValidationException::class);
        $this->assertSame(1, $m->sequence($release));
    }

    public function test_adm_03_ordered_relationships_are_atomic_and_stale_safe(): void
    {
        $m = $this->mutations();
        $owner = $this->actor();
        $a = Artist::factory()->create();
        $b = Artist::factory()->create();
        $r = Release::factory()->create();
        $recording = Recording::factory()->create();
        $alias = $m->addAlias($owner, $a, 0, 'Án Linh — Synthetic', 'Test');
        $this->assertSame('Án Linh — Synthetic', $alias->name);
        $m->addBilling($owner, $r, 0, $a->id, 1, 'Test');
        $m->addBilling($owner, $r, 1, $b->id, 4, 'Test');
        $m->reorderBilling($owner, $r, 2, [['id' => $a->id, 'position' => 4], ['id' => $b->id, 'position' => 1]], 'Test');
        $this->assertSame([$b->id, $a->id], $r->artists()->pluck('artists.id')->all());
        $first = $m->saveTrack($owner, $r, 3, null, $recording->id, 1, 1, null, 'Test');
        $second = $m->saveTrack($owner, $r, 4, null, $recording->id, 1, 3, null, 'Test');
        $m->reorderTracks($owner, $r, 5, [['id' => $first->id, 'medium_no' => 1, 'position' => 3], ['id' => $second->id, 'medium_no' => 1, 'position' => 1]], 'Test');
        $this->assertSame([$second->id, $first->id], $r->tracks()->pluck('id')->all());
        $this->blocked(fn () => $m->reorderTracks($owner, $r, 6, [['id' => $first->id, 'medium_no' => 1, 'position' => 1]], 'Incomplete'), ValidationException::class);
        $this->blocked(fn () => $m->reorderTracks($owner, $r, 6, [['id' => $first->id, 'medium_no' => 1, 'position' => 1], ['id' => $second->id, 'medium_no' => 1, 'position' => 1]], 'Duplicate'), ValidationException::class);
        $this->assertSame(6, $m->sequence($r));
        $this->assertSame(3, $first->fresh()->position);
        $this->assertSame(1, $second->fresh()->position);
    }

    public function test_adm_03_foreign_duplicate_and_overflow_orders_preserve_working_state(): void
    {
        $m = $this->mutations();
        $owner = $this->actor();
        $release = Release::factory()->create();
        $otherRelease = Release::factory()->create();
        $recording = Recording::factory()->create();
        $artist = Artist::factory()->create();
        $otherArtist = Artist::factory()->create();
        $m->addBilling($owner, $release, 0, $artist->id, 1, 'Test');
        $m->addBilling($owner, $release, 1, $otherArtist->id, 4, 'Test');
        $first = $m->saveTrack($owner, $release, 2, null, $recording->id, 1, 1, null, 'Test');
        $second = $m->saveTrack($owner, $release, 3, null, $recording->id, 1, 4, null, 'Test');
        $foreign = $m->saveTrack($owner, $otherRelease, 0, null, $recording->id, 1, 1, null, 'Test');
        $before = $m->snapshot($release);
        $otherBefore = $m->snapshot($otherRelease);

        foreach ([
            [['id' => $first->id, 'medium_no' => 1, 'position' => 1], ['id' => $foreign->id, 'medium_no' => 1, 'position' => 4]],
            [['id' => $first->id, 'medium_no' => 1, 'position' => 1], ['id' => $first->id, 'medium_no' => 1, 'position' => 4]],
            [['id' => $first->id, 'medium_no' => 1, 'position' => 1], ['id' => $second->id, 'medium_no' => 1, 'position' => 2147483647]],
        ] as $rows) {
            $this->blocked(fn () => $m->reorderTracks($owner, $release, 4, $rows, 'Invalid order'), ValidationException::class);
        }
        $this->blocked(fn () => $m->reorderBilling($owner, $release, 4, [['id' => $artist->id, 'position' => 1], ['id' => $otherArtist->id, 'position' => 2147483647]], 'Overflow'), ValidationException::class);
        $this->blocked(fn () => $m->reorderBilling($owner, $release, 3, [['id' => $artist->id, 'position' => 4], ['id' => $otherArtist->id, 'position' => 1]], 'Stale'), CatalogConflict::class);
        $this->assertSame($before, $m->snapshot($release->fresh()));
        $this->assertSame($otherBefore, $m->snapshot($otherRelease->fresh()));
        $this->assertSame(4, $m->sequence($release));
        $this->assertSame(1, $m->sequence($otherRelease));
        $this->assertSame($recording->id, $foreign->fresh()->recording_id);
    }

    public function test_adm_04_relationship_assertion_shape_and_evidence_target(): void
    {
        $m = $this->mutations();
        $owner = $this->actor();
        $a = Artist::factory()->create();
        $other = Artist::factory()->create();
        $source = $this->source($owner);
        $alias = $m->addAlias($owner, $a, 0, 'Synthetic alias', 'Test');
        $values = ['kind' => 'alias', 'artist_alias_id' => $alias->id, 'asserted_alias' => 'Synthetic alias'];
        $claim = $m->addRelationshipClaim($owner, $a, 1, $values, 'Test');
        $conflict = $m->addRelationshipClaim($owner, $a, 2, array_replace($values, ['asserted_alias' => 'Synthetic conflicting spelling']), 'Test');
        $this->assertNotSame($claim->id, $conflict->id);
        $this->blocked(fn () => RelationshipClaim::query()->create($values), QueryException::class);
        $this->blocked(fn () => RelationshipClaim::query()->create(array_replace($values, ['asserted_alias' => null])), QueryException::class);
        $this->blocked(fn () => $claim->update(['asserted_alias' => 'Tamper']), QueryException::class);
        $this->blocked(fn () => $m->addEvidence($owner, $other, 0, $claim, $source, 'Test', 'supports', 'Test'), ValidationException::class);
        $m->addEvidence($owner, $a, 3, $claim, $source, 'Test', 'supports', 'Test');
        $this->assertSame('supported', $claim->evidenceSummary());
        $this->assertSame('unverified', $conflict->evidenceSummary());
        $this->assertSame(0, $claim->verifications()->count());
    }

    public function test_adm_04_relationship_targets_enforce_foreign_keys_and_three_way_xor(): void
    {
        $m = $this->mutations();
        $owner = $this->actor();
        $artist = Artist::factory()->create();
        $source = $this->source($owner);
        $release = Release::factory()->create();
        $otherRelease = Release::factory()->create();
        $recording = Recording::factory()->create();
        $track = $m->saveTrack($owner, $release, 0, null, $recording->id, 1, 1, null, 'Test');
        $values = ['kind' => 'track_placement', 'track_id' => $track->id, 'release_id' => $release->id, 'asserted_recording_id' => $recording->id, 'asserted_medium_no' => 1, 'asserted_position' => 1];
        $claim = RelationshipClaim::query()->create($values);
        $this->blocked(fn () => RelationshipClaim::query()->create($values), QueryException::class);
        $this->blocked(fn () => RelationshipClaim::query()->create(array_replace($values, ['release_id' => $otherRelease->id])), QueryException::class);
        $this->blocked(fn () => RelationshipClaim::query()->create(['kind' => 'release_billing', 'release_id' => $release->id, 'billed_artist_id' => $artist->id, 'asserted_position' => 1]), QueryException::class);
        $metadata = $m->addMetadataClaim($owner, $release, 1, 'title', 'Synthetic title', 'Test');
        $evidence = ['source_id' => $source->id, 'relationship_claim_id' => $claim->id, 'locator' => 'Synthetic entry', 'stance' => 'supports'];
        $this->blocked(fn () => Evidence::query()->create(array_replace($evidence, ['metadata_claim_id' => $metadata->id])), QueryException::class);
        $this->blocked(fn () => Evidence::query()->create(array_replace($evidence, ['relationship_claim_id' => null])), QueryException::class);
        $m->addEvidence($owner, $release, 2, $claim, $source, 'Synthetic entry', 'supports', 'Test');
        $this->blocked(fn () => Evidence::query()->create($evidence), QueryException::class);
        $verification = $this->publication()->verify($owner, $claim, 'accepted', 'Test');
        $attributes = $verification->only($verification->getFillable());
        $this->blocked(fn () => ClaimVerification::query()->create(array_replace($attributes, ['metadata_claim_id' => $metadata->id])), QueryException::class);
        $this->blocked(fn () => ClaimVerification::query()->create(array_replace($attributes, ['relationship_claim_id' => null])), QueryException::class);
        $this->assertSame(1, $claim->evidence()->count());
        $this->assertSame(1, $claim->verifications()->count());
        $this->assertSame(0, $metadata->evidence()->count());
    }

    public function test_adm_05_relationship_verification_fails_closed_after_rights_expiry_and_denial(): void
    {
        $m = $this->mutations();
        $p = $this->publication();
        $owner = $this->actor();
        $artist = Artist::factory()->create();
        $source = Source::factory()->create();
        $reference = $p->recordRights($owner, $source, 'reference_metadata', 'allowed', 'Synthetic only', 'Test');
        $extraction = $p->recordRights($owner, $source, 'factual_extraction', 'allowed', 'Synthetic only', 'Test', null, now()->addHour());
        $name = $this->nameVerification($owner, $artist, $source, 'Synthetic artist');
        $alias = $m->addAlias($owner, $artist, $m->sequence($artist), 'Synthetic alias', 'Test');
        $claim = $m->addRelationshipClaim($owner, $artist, $m->sequence($artist), ['kind' => 'alias', 'artist_alias_id' => $alias->id, 'asserted_alias' => $alias->name], 'Test');
        $id = $this->relationshipVerification($owner, $artist, $source, $claim);
        $revision = $p->createDraft($owner, $artist, [$name, $id], 2);
        $this->publish($owner, $revision);
        $state = $p->verificationState($claim);
        $this->assertTrue($state['current']);
        $this->assertNotNull($p->eligibleProjection($artist));

        $this->travel(2)->hours();
        try {
            $this->assertFalse($p->verificationState($claim)['current']);
            $this->assertFalse($p->verificationState($claim)['rights_ready']);
            $this->assertNull($p->eligibleProjection($artist));
            $this->blocked(fn () => $p->verify($owner, $claim, 'accepted', 'Stale review', $state['token']), CatalogConflict::class);
            $p->recordRights($owner, $source, 'factual_extraction', 'allowed', 'Synthetic renewal', 'Test', $extraction->id);
            $this->assertFalse($p->verificationState($claim)['current']);
            $this->assertTrue($p->verificationState($claim)['rights_ready']);
            $p->verify($owner, $claim, 'accepted', 'Fresh review');
            $this->assertTrue($p->verificationState($claim)['current']);
            $p->recordRights($owner, $source, 'reference_metadata', 'denied', 'Synthetic denial', 'Test', $reference->id);
            $this->assertFalse($p->verificationState($claim)['current']);
            $this->assertNull($p->eligibleProjection($artist));
        } finally {
            $this->travelBack();
        }
    }

    public function test_adm_05_verification_reuses_source_rights_for_multiple_evidence_rows(): void
    {
        $m = $this->mutations();
        $p = $this->publication();
        $owner = $this->actor();
        $artist = Artist::factory()->create();
        $source = $this->source($owner);
        $claim = $m->addMetadataClaim($owner, $artist, $m->sequence($artist), 'display_name', 'Synthetic artist', 'Test');
        foreach (range(1, 5) as $entry) {
            $m->addEvidence($owner, $artist, $m->sequence($artist), $claim, $source, 'Synthetic entry '.$entry, 'supports', 'Test');
        }
        $p->verify($owner, $claim, 'accepted', 'Synthetic review');

        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $state = $p->verificationState($claim);
            $queries = collect(DB::getQueryLog())->pluck('query');
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        $this->assertTrue($state['current']);
        $this->assertTrue($state['rights_ready']);
        $this->assertCount(1, $queries->filter(fn (string $sql) => str_contains($sql, 'from "sources"')));
        $this->assertCount(2, $queries->filter(fn (string $sql) => str_contains($sql, 'from "source_rights"')));
        $this->assertSame('accepted', $state['latest_decision']);
        $this->assertCount(1, $queries->filter(fn (string $sql) => str_contains($sql, 'from "claim_verifications"')));
    }

    public function test_adm_06_catalog_lock_serializes_independent_postgres_connections(): void
    {
        $connection = config('database.connections.pgsql');
        $this->assertIsArray($connection);
        config([
            'database.connections.catalog_lock_a' => $connection,
            'database.connections.catalog_lock_b' => $connection,
        ]);
        DB::purge('catalog_lock_a');
        DB::purge('catalog_lock_b');
        $first = DB::connection('catalog_lock_a');
        $second = DB::connection('catalog_lock_b');

        try {
            $first->beginTransaction();
            $first->select('SELECT pg_advisory_xact_lock(721901, 1)');
            $second->beginTransaction();

            $this->assertSame(
                0,
                (int) $second->selectOne('SELECT CASE WHEN pg_try_advisory_xact_lock(721901, 1) THEN 1 ELSE 0 END AS acquired')->acquired,
            );

            $first->rollBack();

            $this->assertSame(
                1,
                (int) $second->selectOne('SELECT CASE WHEN pg_try_advisory_xact_lock(721901, 1) THEN 1 ELSE 0 END AS acquired')->acquired,
            );
        } finally {
            if ($first->transactionLevel() > 0) {
                $first->rollBack();
            }
            if ($second->transactionLevel() > 0) {
                $second->rollBack();
            }
            DB::purge('catalog_lock_a');
            DB::purge('catalog_lock_b');
        }
    }

    public function test_adm_05_v2_manifest_rejects_conflicting_slots_and_excludes_unselected_claims(): void
    {
        $m = $this->mutations();
        $p = $this->publication();
        $owner = $this->actor();
        $source = $this->source($owner);
        $release = Release::factory()->create();
        $artist = Artist::factory()->create();
        $other = Artist::factory()->create();
        $recording = Recording::factory()->create();
        $name = $this->nameVerification($owner, $release, $source, 'Synthetic release');
        $m->addBilling($owner, $release, $m->sequence($release), $artist->id, 1, 'Test');
        $m->addBilling($owner, $release, $m->sequence($release), $other->id, 2, 'Test');
        $billing = $m->addRelationshipClaim($owner, $release, $m->sequence($release), ['kind' => 'release_billing', 'billed_artist_id' => $artist->id, 'asserted_position' => 1], 'Test');
        $conflictingBilling = $m->addRelationshipClaim($owner, $release, $m->sequence($release), ['kind' => 'release_billing', 'billed_artist_id' => $other->id, 'asserted_position' => 1], 'Test');
        $billingId = $this->relationshipVerification($owner, $release, $source, $billing);
        $conflictingBillingId = $this->relationshipVerification($owner, $release, $source, $conflictingBilling);
        $first = $m->saveTrack($owner, $release, $m->sequence($release), null, $recording->id, 1, 1, null, 'Test');
        $second = $m->saveTrack($owner, $release, $m->sequence($release), null, $recording->id, 1, 2, null, 'Test');
        $values = ['kind' => 'track_placement', 'track_id' => $first->id, 'asserted_recording_id' => $recording->id, 'asserted_medium_no' => 1, 'asserted_position' => 1];
        $firstClaim = $m->addRelationshipClaim($owner, $release, $m->sequence($release), $values, 'Test');
        $secondClaim = $m->addRelationshipClaim($owner, $release, $m->sequence($release), array_replace($values, ['track_id' => $second->id, 'asserted_position' => 2]), 'Test');
        $conflictingTrack = $m->addRelationshipClaim($owner, $release, $m->sequence($release), array_replace($values, ['track_id' => $second->id]), 'Test');
        $firstId = $this->relationshipVerification($owner, $release, $source, $firstClaim);
        $secondId = $this->relationshipVerification($owner, $release, $source, $secondClaim);
        $conflictingTrackId = $this->relationshipVerification($owner, $release, $source, $conflictingTrack);
        $manifest = [$name, $billingId, $firstId, $secondId];

        $this->blocked(fn () => $p->createDraft($owner, $release, [...$manifest, $conflictingBillingId], 2), DomainException::class);
        $this->blocked(fn () => $p->createDraft($owner, $release, [$name, $billingId, $firstId, $conflictingTrackId], 2), DomainException::class);
        $this->blocked(fn () => $p->createDraft($owner, $release, [...$manifest, $conflictingTrackId], 2), DomainException::class);
        $this->assertSame(0, $release->revisions()->count());
        $revision = $p->createDraft($owner, $release, $manifest, 2);
        $payload = $revision->payload;
        $this->assertSame(['title' => 'Synthetic release'], $payload['fields']);
        $this->assertCount(1, $payload['billing']);
        $this->assertSame($artist->id, $payload['billing'][0]['artist_id']);
        $this->assertSame(1, $payload['billing'][0]['position']);
        $this->assertSame([$recording->id, $recording->id], array_column($payload['tracks'], 'recording_id'));
        $this->assertSame([1, 2], array_column($payload['tracks'], 'position'));
        $this->assertSame([], $payload['credits']);
        $this->assertEqualsCanonicalizing(['schema', 'entity_id', 'fields', 'credits', 'billing', 'tracks'], array_keys($payload));
    }

    public function test_adm_05_and_06_v2_publication_isolated_from_working_order_and_dependencies(): void
    {
        $m = $this->mutations();
        $p = $this->publication();
        $owner = $this->actor();
        $source = $this->source($owner);
        $artist = Artist::factory()->create();
        $recording = Recording::factory()->create();
        $release = Release::factory()->create();
        $name = $this->nameVerification($owner, $artist, $source, 'Synthetic artist');
        $v1 = $p->createDraft($owner, $artist, [$name]);
        $this->publish($owner, $v1);
        $this->assertSame(1, $p->eligibleProjection($artist)['schema']);
        $alias = $m->addAlias($owner, $artist, $m->sequence($artist), 'Synthetic alias', 'Test');
        $claim = $m->addRelationshipClaim($owner, $artist, $m->sequence($artist), ['kind' => 'alias', 'artist_alias_id' => $alias->id, 'asserted_alias' => $alias->name], 'Test');
        $aliasVerification = $this->relationshipVerification($owner, $artist, $source, $claim);
        $v2 = $p->createDraft($owner, $artist, [$name, $aliasVerification], 2);
        $this->publish($owner, $v2, $v1->id);
        $this->assertSame('Synthetic alias', $p->eligibleProjection($artist)['aliases'][0]['name']);
        $this->assertSame(1, $v1->fresh()->payload['schema']);
        $recordingName = $this->nameVerification($owner, $recording, $source, 'Synthetic recording');
        $this->blocked(fn () => $p->createDraft($owner, $recording, [$recordingName], 2), DomainException::class);
        $m->addBilling($owner, $recording, $m->sequence($recording), $artist->id, 1, 'Test');
        $billing = $m->addRelationshipClaim($owner, $recording, $m->sequence($recording), ['kind' => 'recording_billing', 'billed_artist_id' => $artist->id, 'asserted_position' => 1], 'Test');
        $recordingRevision = $p->createDraft($owner, $recording, [$recordingName, $this->relationshipVerification($owner, $recording, $source, $billing)], 2);
        $this->publish($owner, $recordingRevision);
        $releaseName = $this->nameVerification($owner, $release, $source, 'Synthetic release');
        $m->addBilling($owner, $release, $m->sequence($release), $artist->id, 1, 'Test');
        $releaseBilling = $m->addRelationshipClaim($owner, $release, $m->sequence($release), ['kind' => 'release_billing', 'billed_artist_id' => $artist->id, 'asserted_position' => 1], 'Test');
        $billingId = $this->relationshipVerification($owner, $release, $source, $releaseBilling);
        $this->blocked(fn () => $p->createDraft($owner, $release, [$releaseName, $billingId], 2), DomainException::class);
        $track = $m->saveTrack($owner, $release, $m->sequence($release), null, $recording->id, 1, 1, null, 'Test');
        $placement = $m->addRelationshipClaim($owner, $release, $m->sequence($release), ['kind' => 'track_placement', 'track_id' => $track->id, 'asserted_recording_id' => $recording->id, 'asserted_medium_no' => 1, 'asserted_position' => 1], 'Test');
        $placementId = $this->relationshipVerification($owner, $release, $source, $placement);
        $repeated = $m->saveTrack($owner, $release, $m->sequence($release), null, $recording->id, 1, 3, null, 'Test');
        $repeatedPlacement = $m->addRelationshipClaim($owner, $release, $m->sequence($release), ['kind' => 'track_placement', 'track_id' => $repeated->id, 'asserted_recording_id' => $recording->id, 'asserted_medium_no' => 1, 'asserted_position' => 3], 'Test');
        $repeatedId = $this->relationshipVerification($owner, $release, $source, $repeatedPlacement);
        $releaseRevision = $p->createDraft($owner, $release, [$releaseName, $billingId, $placementId, $repeatedId], 2);
        $this->publish($owner, $releaseRevision);
        $this->get('/search?q=alias')->assertOk()->assertInertia(fn (Assert $page) => $page->has('items', 1)->where('items.0.id', $artist->id));
        $this->get('/artists/'.$artist->id)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('record.aliases.0.name', 'Synthetic alias')
            ->has('record.related', 2)
            ->where('record.related.0.id', $release->id)
            ->where('record.related.1.id', $recording->id));
        $this->get('/recordings/'.$recording->id)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('record.billing.0.name', 'Synthetic artist')
            ->has('record.related', 1)
            ->where('record.related.0.id', $release->id));
        $this->get('/releases/'.$release->id)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('record.billing.0.artist_id', $artist->id)
            ->where('record.tracks.0.recording_id', $recording->id)
            ->where('record.tracks.0.name', 'Synthetic recording')
            ->where('record.tracks.0.position', 1)
            ->has('record.tracks', 2)
            ->where('record.tracks.1.recording_id', $recording->id)
            ->where('record.tracks.1.position', 3)
            ->missing('record.tracks.0.track_id'));
        $original = $p->eligibleProjection($release);
        $this->assertSame($recording->id, $original['tracks'][0]['recording_id']);
        $m->reorderTracks($owner, $release, $m->sequence($release), [['id' => $track->id, 'medium_no' => 1, 'position' => 5], ['id' => $repeated->id, 'medium_no' => 1, 'position' => 3]], 'Working reorder');
        $this->assertSame($original, $p->eligibleProjection($release));
        $p->transition($owner, $recordingRevision, 'withdrawn', 'Synthetic withdrawal', 3);
        $this->assertNull($p->eligibleProjection($release));
        $this->get('/releases/'.$release->id)->assertNotFound();
        $this->get('/recordings/'.$recording->id)->assertNotFound();
        $this->get('/artists/'.$artist->id)->assertOk()->assertInertia(fn (Assert $page) => $page->has('record.related', 0));
        $m->addEvidence($owner, $artist, $m->sequence($artist), $claim, $source, 'Synthetic dispute', 'disputes', 'Test');
        $this->assertNull($p->eligibleProjection($artist));
    }
}
