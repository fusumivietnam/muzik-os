<?php

namespace Tests\Feature\Catalog;

use App\Models\Artist;
use App\Models\CatalogRevision;
use App\Models\CatalogRevisionEvent;
use App\Models\ClaimVerification;
use App\Models\Credit;
use App\Models\Evidence;
use App\Models\MetadataClaim;
use App\Models\Recording;
use App\Models\Release;
use App\Models\Source;
use App\Models\SourceRight;
use App\Models\User;
use App\Services\Catalog\PublicationService;
use Closure;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PublicationTest extends TestCase
{
    use RefreshDatabase;

    private function actor(string $role = 'owner'): User
    {
        return User::factory()->create(['catalog_role' => $role]);
    }

    private function service(): PublicationService
    {
        return app(PublicationService::class);
    }

    private function permittedSource(User $owner): Source
    {
        $source = Source::factory()->create();
        foreach (['reference_metadata', 'factual_extraction'] as $scope) {
            $this->service()->recordRights($owner, $source, $scope, 'allowed', 'Synthetic decision', 'Test only; not actual permission');
        }

        return $source;
    }

    private function nameClaim(Artist $artist, Source $source, string $name = 'Synthetic published artist'): MetadataClaim
    {
        $claim = MetadataClaim::factory()->for($artist)->create(['field' => 'display_name', 'asserted_value' => $name]);
        Evidence::factory()->for($source)->create(['credit_id' => null, 'metadata_claim_id' => $claim->id]);

        return $claim;
    }

    private function draft(User $owner, Artist $artist, Source $source, string $name = 'Synthetic published artist'): CatalogRevision
    {
        $claim = $this->nameClaim($artist, $source, $name);
        $verification = $this->service()->verify($owner, $claim, 'accepted', 'Synthetic verification');

        return $this->service()->createDraft($owner, $artist, [$verification->id]);
    }

    private function accept(User $owner, CatalogRevision $revision): void
    {
        $this->service()->transition($owner, $revision, 'submitted', 'Synthetic submit', 0);
        $this->service()->transition($owner, $revision, 'accepted', 'Synthetic review', 1);
    }

    private function publish(User $owner, CatalogRevision $revision, ?int $active = null): void
    {
        $this->accept($owner, $revision);
        $this->service()->transition($owner, $revision, 'published', 'Synthetic publish', 2, $active);
    }

    public function test_pub_01_authorization_and_role_tampering(): void
    {
        $ordinary = User::factory()->create();
        $unverified = User::factory()->unverified()->create(['catalog_role' => 'owner']);
        $editor = $this->actor('editor');
        $reviewer = $this->actor('reviewer');
        $publisher = $this->actor('publisher');
        $owner = $this->actor();
        $this->assertFalse(Gate::allows('catalog.view'));
        foreach ([$ordinary, $unverified] as $user) {
            foreach (['view', 'edit', 'review', 'publish', 'rights'] as $ability) {
                $this->assertFalse(Gate::forUser($user)->allows('catalog.'.$ability));
            }
        }

        foreach ([$editor, $reviewer, $publisher, $owner] as $user) {
            $this->assertTrue(Gate::forUser($user)->allows('catalog.view'));
        }
        $this->assertTrue(Gate::forUser($editor)->allows('catalog.edit'));
        $this->assertTrue(Gate::forUser($reviewer)->allows('catalog.review'));
        $this->assertTrue(Gate::forUser($publisher)->allows('catalog.publish'));
        $this->assertFalse(Gate::forUser($editor)->allows('catalog.publish'));
        $this->assertFalse(Gate::forUser($editor)->allows('catalog.review'));
        $this->assertFalse(Gate::forUser($reviewer)->allows('catalog.publish'));
        $this->assertFalse(Gate::forUser($publisher)->allows('catalog.review'));
        $this->assertFalse(Gate::forUser($publisher)->allows('catalog.rights'));
        $this->assertTrue(Gate::forUser($owner)->allows('catalog.rights'));
        $this->assertFalse($ordinary->isFillable('catalog_role'));
        $this->assertArrayNotHasKey('catalog_role', $owner->toArray());
        $this->actingAs($ordinary)->patch(route('profile.update'), [
            'name' => 'Synthetic user',
            'email' => $ordinary->email,
            'catalog_role' => 'owner',
        ])->assertSessionHasNoErrors();
        $this->assertNull($ordinary->fresh()->catalog_role);

        $source = Source::factory()->create();
        $this->denied(fn () => $this->service()->recordRights($publisher, $source, 'reference_metadata', 'allowed', 'Synthetic', 'Test only'));
        $this->denied(fn () => $this->service()->verify($editor, MetadataClaim::factory()->create(), 'rejected', 'Synthetic'));
        $owner->forceFill(['catalog_role' => null])->save();
        $this->denied(fn () => $this->service()->recordRights($owner, $source, 'reference_metadata', 'allowed', 'Synthetic', 'Test only'));
    }

    public function test_pub_02_lifecycle_and_immutable_manifest(): void
    {
        $owner = $this->actor();
        $artist = Artist::factory()->create();
        $source = $this->permittedSource($owner);
        $revision = $this->draft($owner, $artist, $source);
        $this->assertNull($this->service()->eligibleProjection($artist));
        $this->blocked(fn () => $this->service()->transition($owner, $revision, 'published', 'Invalid skip', 0));
        $this->service()->transition($owner, $revision, 'submitted', 'Synthetic submit', 0);
        $this->assertNull($this->service()->eligibleProjection($artist));
        $extra = ClaimVerification::factory()->create();
        $this->rejected(fn () => $revision->verifications()->attach($extra->id), '23514');
        $this->rejected(fn () => $revision->verifications()->detach(), '23514');
        $this->rejected(fn () => $revision->update(['payload' => ['invalid' => true]]), '23514');
        $this->service()->transition($owner, $revision, 'accepted', 'Synthetic review', 1);
        $this->assertNull($this->service()->eligibleProjection($artist));
        $event = $this->service()->transition($owner, $revision, 'published', 'Synthetic publish', 2);
        $this->assertSame($owner->id, $event->actor_id);
        $this->assertSame('Synthetic publish', $event->reason);
        $this->assertSame(3, $revision->events()->count());
        $this->rejected(fn () => $event->update(['reason' => 'Tampered']), '23514');
        $this->rejected(fn () => $event->delete(), '23514');
        $other = $this->draft($owner, $artist, $source, 'Synthetic rejected draft');
        $this->service()->transition($owner, $other, 'submitted', 'Synthetic submit', 0);
        $this->service()->transition($owner, $other, 'rejected', 'Synthetic rejection', 1);
        $this->blocked(fn () => $this->service()->transition($owner, $other, 'published', 'Invalid rejection bypass', 2, $revision->id));
    }

    public function test_pub_03_verification_is_exact_and_invalidated_by_evidence(): void
    {
        $owner = $this->actor();
        $artist = Artist::factory()->create();
        $source = $this->permittedSource($owner);
        $claim = $this->nameClaim($artist, $source);
        $this->assertSame('supported', $claim->evidenceSummary());
        $this->assertSame(0, $claim->verifications()->count());
        $this->blocked(fn () => $this->service()->createDraft($owner, $artist, []));
        $verification = $this->service()->verify($owner, $claim, 'accepted', 'Synthetic accepted');
        $this->blocked(fn () => $this->service()->createDraft($owner, Artist::factory()->create(), [$verification->id]));
        $revision = $this->service()->createDraft($owner, $artist, [$verification->id]);
        $this->publish($owner, $revision);
        $this->assertNotNull($this->service()->eligibleProjection($artist));
        $source->update(['title' => 'Synthetic changed source']);
        $this->assertNull($this->service()->eligibleProjection($artist));
        $new = $this->service()->verify($owner, $claim, 'accepted', 'Synthetic new decision');
        $this->assertNotSame($verification->evidence_digest, $new->evidence_digest);
        Evidence::factory()->for($source)->create(['credit_id' => null, 'metadata_claim_id' => $claim->id, 'stance' => 'disputes']);
        $this->blocked(fn () => $this->service()->verify($owner, $claim, 'accepted', 'Disputed'));
        $this->blocked(fn () => $this->service()->createDraft($owner, $artist, [$new->id]));
        $this->rejected(fn () => $verification->update(['decision' => 'rejected']), '23514');

        $release = Release::factory()->create();
        $date = MetadataClaim::factory()->create(['artist_id' => null, 'release_id' => $release->id, 'field' => 'release_date', 'asserted_value' => ['year' => 2024, 'month' => 2]]);
        Evidence::factory()->for($source)->create(['credit_id' => null, 'metadata_claim_id' => $date->id]);
        $a = $this->service()->verify($owner, $date, 'accepted', 'Synthetic date');
        $date->update(['asserted_value' => ['month' => 2, 'year' => 2024]]);
        $b = $this->service()->verify($owner, $date, 'accepted', 'Same date');
        $this->assertSame($a->evidence_digest, $b->evidence_digest);
        $date->update(['asserted_value' => ['year' => 2025]]);
        $c = $this->service()->verify($owner, $date, 'accepted', 'Changed date');
        $this->assertNotSame($b->evidence_digest, $c->evidence_digest);
    }

    public function test_pub_04_rights_scope_expiry_and_revocation_fail_closed(): void
    {
        $owner = $this->actor();
        $artist = Artist::factory()->create();
        $source = Source::factory()->create();
        $claim = $this->nameClaim($artist, $source);
        $verification = $this->service()->verify($owner, $claim, 'accepted', 'Support without rights');
        $this->blocked(fn () => $this->service()->createDraft($owner, $artist, [$verification->id]));
        $reference = $this->service()->recordRights($owner, $source, 'reference_metadata', 'allowed', 'Synthetic', 'Test only');
        $verification = $this->service()->verify($owner, $claim, 'accepted', 'Wrong scope only');
        $this->blocked(fn () => $this->service()->createDraft($owner, $artist, [$verification->id]));
        $extraction = $this->service()->recordRights($owner, $source, 'factual_extraction', 'allowed', 'Synthetic', 'Test only', null, now()->addDay());
        $this->blocked(fn () => $this->service()->recordRights($owner, $source, 'quotation', 'allowed', 'Synthetic', 'Wrong predecessor', $reference->id));
        $verification = $this->service()->verify($owner, $claim, 'accepted', 'Synthetic verification');
        $revision = $this->service()->createDraft($owner, $artist, [$verification->id]);
        $this->publish($owner, $revision);
        $this->assertNotNull($this->service()->eligibleProjection($artist));
        $this->travel(2)->days();
        $this->assertNull($this->service()->eligibleProjection($artist));
        $this->travelBack();
        $this->assertNotNull($this->service()->eligibleProjection($artist));
        $this->service()->recordRights($owner, $source, 'factual_extraction', 'denied', 'Synthetic', 'Revoked', $extraction->id);
        $this->assertNull($this->service()->eligibleProjection($artist));
        $this->blocked(fn () => $this->service()->recordRights($owner, $source, 'factual_extraction', 'allowed', 'Synthetic', 'Stale', $extraction->id));
        $this->rejected(fn () => $reference->update(['decision' => 'denied']), '23514');

        $legacy = Source::factory()->create();
        SourceRight::factory()->for($legacy)->create(['decision' => 'allowed']);
        $this->blocked(fn () => $this->service()->recordRights($owner, $legacy, 'reference_metadata', 'allowed', 'Synthetic', 'Legacy ambiguous'));
        $this->rejected(fn () => SourceRight::factory()->for($source)->create([
            'recorded_by' => $owner->id, 'reason' => 'Wrong scope', 'use_scope' => 'quotation', 'supersedes_id' => $reference->id,
        ]), '23514');
    }

    public function test_pub_05_projection_replacement_dependencies_and_withdrawal(): void
    {
        $owner = $this->actor();
        $artist = Artist::factory()->create();
        $source = $this->permittedSource($owner);
        $first = $this->draft($owner, $artist, $source);
        $this->publish($owner, $first);
        $original = $this->service()->eligibleProjection($artist);
        $this->assertSame(['schema' => 1, 'entity_id' => $artist->id, 'fields' => ['display_name' => 'Synthetic published artist'], 'credits' => []], $original);
        $artist->update(['display_name' => 'Synthetic private draft edit']);
        $second = $this->draft($owner, $artist, $source, 'Synthetic replacement');
        $this->assertSame($original, $this->service()->eligibleProjection($artist));
        $this->publish($owner, $second, $first->id);
        $this->assertSame('superseded', $first->events()->reorder('sequence', 'desc')->first()->action);
        $this->assertSame('Synthetic replacement', $this->service()->eligibleProjection($artist)['fields']['display_name']);

        $recording = Recording::factory()->create();
        $title = MetadataClaim::factory()->create(['artist_id' => null, 'recording_id' => $recording->id, 'field' => 'title', 'asserted_value' => 'Synthetic title']);
        Evidence::factory()->for($source)->create(['credit_id' => null, 'metadata_claim_id' => $title->id]);
        $credit = Credit::factory()->for($artist)->for($recording)->create();
        Evidence::factory()->for($source)->for($credit)->create();
        $titleVerification = $this->service()->verify($owner, $title, 'accepted', 'Synthetic');
        $creditVerification = $this->service()->verify($owner, $credit, 'accepted', 'Synthetic');
        $revision = $this->service()->createDraft($owner, $recording, [$titleVerification->id, $creditVerification->id]);
        $this->publish($owner, $revision);
        $projection = $this->service()->eligibleProjection($recording);
        $this->assertSame($artist->id, $projection['credits'][0]['artist_id']);
        $this->get('/recordings/'.$recording->id)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('record.credits', 1)
            ->where('record.credits.0.artist_id', $artist->id)
            ->where('record.credits.0.name', 'Synthetic replacement')
            ->where('record.credits.0.role', $credit->creditRole()->firstOrFail()->code)
            ->missing('record.credits.0.credit_id')
            ->has('record.billing', 0)
            ->has('record.tracks', 0)
            ->has('record.citations', 2));
        $this->get('/artists/'.$artist->id)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('record.related', 1)
            ->where('record.related.0.id', $recording->id)
            ->where('record.related.0.type', 'recordings'));
        $this->assertArrayNotHasKey('reviewer_id', $projection);
        $this->assertArrayNotHasKey('decision_reference', $projection);
        $this->service()->transition($owner, $second, 'withdrawn', 'Synthetic withdraw', 3);
        $this->assertNull($this->service()->eligibleProjection($artist));
        $this->assertNull($this->service()->eligibleProjection($recording));
        $this->get('/artists/'.$artist->id)->assertNotFound();
        $this->get('/recordings/'.$recording->id)->assertNotFound();
    }

    public function test_pub_06_stale_commands_rollback_and_lock_is_transaction_scoped(): void
    {
        $owner = $this->actor();
        $artist = Artist::factory()->create();
        $source = $this->permittedSource($owner);
        $first = $this->draft($owner, $artist, $source);
        $this->publish($owner, $first);
        $second = $this->draft($owner, $artist, $source, 'Synthetic second');
        $this->accept($owner, $second);
        $this->blocked(fn () => $this->service()->transition($owner, $second, 'published', 'Stale active', 2));
        $this->blocked(fn () => $this->service()->transition($owner, $second, 'published', 'Stale sequence', 1, $first->id));
        $this->assertSame('published', $first->events()->reorder('sequence', 'desc')->first()->action);
        $this->assertSame(2, $second->events()->count());
        $this->assertNotNull($this->service()->eligibleProjection($artist));
        $this->service()->transition($owner, $second, 'published', 'Valid replacement', 2, $first->id);
        $this->assertSame('superseded', $first->events()->reorder('sequence', 'desc')->first()->action);

        $config = config('database.connections.pgsql');
        config(['database.connections.publication_lock_probe' => $config]);
        try {
            $connection = DB::connection('publication_lock_probe');
            $connection->beginTransaction();
            // RefreshDatabase holds the first connection's transaction open.
            $row = $connection->selectOne('SELECT pg_try_advisory_xact_lock(721901, 1) AS acquired');
            $this->assertFalse($row->acquired);
            $connection->rollBack();
        } finally {
            DB::purge('publication_lock_probe');
        }
    }

    public function test_pub_07_database_integrity_and_internal_only(): void
    {
        Http::preventStrayRequests();
        foreach (['catalog_revisions', 'claim_verifications', 'catalog_revision_verifications', 'catalog_revision_events'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->assertNull(User::factory()->create()->catalog_role);
        $this->rejected(fn () => User::factory()->create(['catalog_role' => 'admin']), '23514');
        $this->rejected(fn () => CatalogRevision::factory()->create(['artist_id' => null]), '23514');
        $this->rejected(fn () => ClaimVerification::factory()->create(['metadata_claim_id' => null]), '23514');
        $this->rejected(fn () => CatalogRevision::factory()->create(['created_by' => 0]), '23503');
        $revision = CatalogRevision::factory()->create();
        $this->rejected(fn () => CatalogRevisionEvent::factory()->for($revision, 'revision')->create(['action' => 'published']), '23514');
        $this->rejected(fn () => CatalogRevisionEvent::factory()->for($revision, 'revision')->create(['sequence' => 2]), '23514');
        $this->rejected(fn () => $revision->delete(), '23514');
        $this->get('/catalog')->assertNotFound();
        $this->get('/register')->assertNotFound();
        Http::assertNothingSent();
    }

    private function blocked(Closure $operation): void
    {
        try {
            $operation();
            $this->fail('Expected catalog rule rejection.');
        } catch (DomainException) {
            $this->addToAssertionCount(1);
        }
    }

    private function denied(Closure $operation): void
    {
        try {
            $operation();
            $this->fail('Expected authorization denial.');
        } catch (AuthorizationException) {
            $this->addToAssertionCount(1);
        }
    }

    private function rejected(Closure $operation, string $state): void
    {
        try {
            DB::transaction($operation);
            $this->fail('Expected database rejection.');
        } catch (QueryException $exception) {
            $this->assertSame($state, $exception->errorInfo[0]);
        }
    }
}
