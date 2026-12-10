<?php

namespace Tests\Feature\Catalog;

use App\Models\Artist;
use App\Models\CatalogMutationEvent;
use App\Models\CatalogRevision;
use App\Models\Recording;
use App\Models\Release;
use App\Models\Source;
use App\Models\User;
use App\Services\Catalog\CatalogMutationService;
use App\Services\Catalog\ListeningLinkPolicy;
use App\Services\Catalog\PublicationService;
use App\Services\Catalog\PublicCatalog;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ListeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_synthetic_policy_is_opt_in_and_rejects_invalid_destinations(): void
    {
        $recording = Recording::factory()->create();
        $policy = app(ListeningLinkPolicy::class);
        $link = ['provider' => 'synthetic', 'url' => 'https://example.invalid/recording/a', 'provider_target_id' => 'a'];
        $this->assertFalse(config('catalog.synthetic_listening') === true);
        try {
            $policy->normalize($recording, [$link]);
            $this->fail('Synthetic provider accepted without opt-in.');
        } catch (DomainException) {
            $this->assertTrue(true);
        }
        config(['catalog.synthetic_listening' => true]);
        $this->assertSame([$link], $policy->normalize($recording, [$link]));
        $numeric = array_map(fn ($id) => ['provider' => 'synthetic', 'url' => 'https://example.invalid/recording/'.$id, 'provider_target_id' => $id], ['2', '10', '02']);
        $this->assertSame(['02', '10', '2'], array_column($policy->normalize($recording, $numeric), 'provider_target_id'));
        $this->assertSame($policy->normalize($recording, $numeric), $policy->normalize($recording, array_reverse($numeric)));
        $eight = array_map(fn ($id) => ['provider' => 'synthetic', 'url' => 'https://example.invalid/recording/'.$id, 'provider_target_id' => $id], range('a', 'h'));
        $this->assertCount(8, $policy->normalize($recording, $eight));
        $oversized = array_map(fn ($id) => ['provider' => 'synthetic', 'url' => 'https://example.invalid/recording/'.$id, 'provider_target_id' => $id], array_map(fn ($i) => hash('sha512', 'long-target-'.$i), range(1, 8)));
        foreach ([
            $oversized,
            [],
            [$link, $link],
            array_fill(0, 9, $link),
            [array_replace($link, ['provider' => 'unknown'])],
            [array_replace($link, ['url' => 'https://example.invalid/release/a'])],
            [array_replace($link, ['url' => 'https://example.invalid/recording/a?x=1'])],
            [array_replace($link, ['url' => 'https://example.invalid@evil.invalid/recording/a'])],
            [array_replace($link, ['url' => 'http://example.invalid/recording/a'])],
            [array_replace($link, ['url' => 'https://example.invalid/recording/b'])],
            [array_replace($link, ['url' => 'https://example.invalid:443/recording/a'])],
            [array_replace($link, ['url' => 'https://example.invalid/recording/a#x'])],
            [array_replace($link, ['url' => 'https://example.invalid/recording/%61'])],
            [$link + ['extra' => 'bad']],
        ] as $invalid) {
            try {
                $policy->normalize($recording, $invalid);
                $this->fail('Invalid listening assertion accepted.');
            } catch (DomainException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_postgresql_accepts_bounded_index_entry_and_rejects_invalid_shape(): void
    {
        $recording = Recording::factory()->create();
        $links = [];
        for ($i = 0; $i < 3; $i++) {
            $id = substr(hash('sha512', 'synthetic-id-'.$i), 0, 128);
            $url = 'https://example.invalid/'.hash('sha512', 'synthetic-url-'.$i).hash('sha512', 'second-'.$i).substr(hash('sha512', 'third-'.$i), 0, 96);
            $links[] = ['provider' => 'synthetic', 'provider_target_id' => $id, 'url' => $url];
        }
        $json = json_encode($links, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        DB::table('metadata_claims')->insert(['recording_id' => $recording->id, 'field' => 'listening_links', 'asserted_value' => $json]);
        $size = DB::selectOne('SELECT octet_length(asserted_value::text) AS bytes FROM metadata_claims WHERE recording_id = ?', [$recording->id]);
        $this->assertGreaterThan(1600, (int) $size->bytes);
        $this->assertLessThanOrEqual(1800, (int) $size->bytes);
        foreach ([[], [$links[0], $links[0]], [...$links, $links[0] + ['extra' => 'bad']]] as $invalid) {
            try {
                DB::transaction(fn () => DB::table('metadata_claims')->insert([
                    'recording_id' => $recording->id,
                    'field' => 'listening_links',
                    'asserted_value' => json_encode($invalid, JSON_THROW_ON_ERROR),
                ]));
                $this->fail('Invalid database assertion accepted.');
            } catch (QueryException $error) {
                $this->assertSame('23514', $error->errorInfo[0]);
            }
        }
    }

    public function test_listening_mutations_require_authorized_current_editor_and_audit(): void
    {
        config(['catalog.synthetic_listening' => true]);
        $recording = Recording::factory()->create();
        $editor = User::factory()->create(['catalog_role' => 'editor']);
        $reviewer = User::factory()->create(['catalog_role' => 'reviewer']);
        $endpoint = '/admin/catalog/recordings/'.$recording->id.'/provenance/metadata-claim';
        $input = ['expected' => 0, 'reason' => 'Synthetic listening assertion', 'field' => 'listening_links', 'value' => [['provider' => 'synthetic', 'url' => 'https://example.invalid/recording/a', 'provider_target_id' => 'a']]];
        $this->postJson($endpoint, $input)->assertUnauthorized();
        $this->actingAs($reviewer)->postJson($endpoint, $input)->assertForbidden();
        $this->actingAs($editor)->postJson($endpoint, $input)->assertRedirect();
        $this->postJson($endpoint, $input)->assertConflict();
        $this->assertSame(1, $recording->metadataClaims()->count());
        $event = CatalogMutationEvent::query()->where('recording_id', $recording->id)->sole();
        $this->assertSame($editor->id, $event->actor_id);
        $this->assertSame(1, $event->sequence);
        $this->assertSame('claim_add', $event->action);
        $this->assertSame($input['reason'], $event->reason);
        $this->getJson('/recordings/'.$recording->id.'/listening')->assertNotFound();
    }

    public function test_verified_links_require_separate_rights_and_revocation_hides_revision(): void
    {
        config(['catalog.synthetic_listening' => true]);
        $owner = User::factory()->create(['catalog_role' => 'owner']);
        $artist = Artist::factory()->create();
        $recording = Recording::factory()->create();
        $source = Source::factory()->create(['title' => 'Synthetic listening evidence', 'reference_uri' => 'https://example.invalid/internal-evidence']);
        $p = app(PublicationService::class);
        $m = app(CatalogMutationService::class);
        foreach (['reference_metadata', 'factual_extraction'] as $scope) {
            $p->recordRights($owner, $source, $scope, 'allowed', 'Synthetic decision', 'Test only');
        }
        $name = $m->addMetadataClaim($owner, $artist, 0, 'display_name', 'Synthetic artist', 'Test');
        $m->addEvidence($owner, $artist, 1, $name, $source, 'Synthetic name', 'supports', 'Test');
        $artistVerification = $p->verify($owner, $name, 'accepted', 'Test');
        $this->publish($p, $owner, $p->createDraft($owner, $artist, [$artistVerification->id]));
        $title = $m->addMetadataClaim($owner, $recording, 0, 'title', 'Synthetic listening recording', 'Test');
        $m->addEvidence($owner, $recording, 1, $title, $source, 'Synthetic title', 'supports', 'Test');
        $titleVerification = $p->verify($owner, $title, 'accepted', 'Test');
        $m->addBilling($owner, $recording, 2, $artist->id, 1, 'Test');
        $billing = $m->addRelationshipClaim($owner, $recording, 3, ['kind' => 'recording_billing', 'billed_artist_id' => $artist->id, 'asserted_position' => 1], 'Test');
        $m->addEvidence($owner, $recording, 4, $billing, $source, 'Synthetic billing', 'supports', 'Test');
        $billingVerification = $p->verify($owner, $billing, 'accepted', 'Test');
        $url = 'https://example.invalid/recording/a';
        $claim = $m->addMetadataClaim($owner, $recording, 5, 'listening_links', [['provider' => 'synthetic', 'url' => $url, 'provider_target_id' => 'a']], 'Test');
        $m->addEvidence($owner, $recording, 6, $claim, $source, 'Exact synthetic destination', 'supports', 'Test');
        $this->assertFalse($p->verificationState($claim)['rights_ready']);
        try {
            $p->verify($owner, $claim, 'accepted', 'Test');
            $this->fail('Accepted without external link permission.');
        } catch (DomainException) {
            $this->assertTrue(true);
        }
        $right = $p->recordRights($owner, $source, 'external_link', 'allowed', 'Synthetic decision', 'Test only', null, now()->addDay());
        $verification = $p->verify($owner, $claim, 'accepted', 'Test');
        $this->assertTrue($p->verificationState($title)['current']);
        $this->assertArrayNotHasKey('external_right_id', $titleVerification->evidence_snapshot[0]);
        $ids = [$titleVerification->id, $billingVerification->id, $verification->id];
        try {
            $p->createDraft($owner, $recording, [$titleVerification->id, $verification->id], 1);
            $this->fail('V1 accepted listening assertion.');
        } catch (DomainException) {
            $this->assertTrue(true);
        }
        $revision = $p->createDraft($owner, $recording, $ids, 2);
        $endpoint = '/recordings/'.$recording->id.'/listening';
        $this->getJson($endpoint)->assertNotFound();
        $this->publish($p, $owner, $revision);
        $response = $this->getJson($endpoint)->assertOk()->assertJsonPath('links.0.url', $url)
            ->assertJsonMissingPath('links.0.provider_target_id')->assertJsonCount(1, 'links');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $response->assertExactJson([
            'id' => $recording->id,
            'title' => 'Synthetic listening recording',
            'artists' => [['id' => $artist->id, 'name' => 'Synthetic artist']],
            'releases' => [],
            'links' => [['provider' => 'synthetic', 'url' => $url]],
        ]);
        $this->travel(2)->days();
        $this->getJson($endpoint)->assertNotFound()->assertExactJson(['message' => 'Not found.']);
        $this->travelBack();
        $this->getJson($endpoint)->assertOk();
        $this->get('/recordings/'.$recording->id)->assertOk()->assertDontSee($url);
        $catalog = app(PublicCatalog::class);
        DB::enableQueryLog();
        try {
            $dto = $catalog->listening('recordings', $recording->id);
            $count = count(DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        fwrite(STDERR, sprintf("Listening query count (3 assertions, 1 billed artist, no related release): %d\n", $count));
        $this->assertNotNull($dto);
        $this->assertCount(1, $dto['links']);
        $this->assertLessThanOrEqual(100, $count);
        $this->assertGreaterThan(0, $count);
        $release = Release::factory()->create();
        $releaseTitle = $m->addMetadataClaim($owner, $release, 0, 'title', 'Synthetic related release', 'Test');
        $m->addEvidence($owner, $release, 1, $releaseTitle, $source, 'Synthetic release title', 'supports', 'Test');
        $releaseTitleId = $p->verify($owner, $releaseTitle, 'accepted', 'Test')->id;
        $m->addBilling($owner, $release, 2, $artist->id, 1, 'Test');
        $releaseBilling = $m->addRelationshipClaim($owner, $release, 3, ['kind' => 'release_billing', 'billed_artist_id' => $artist->id, 'asserted_position' => 1], 'Test');
        $m->addEvidence($owner, $release, 4, $releaseBilling, $source, 'Synthetic billing', 'supports', 'Test');
        $releaseBillingId = $p->verify($owner, $releaseBilling, 'accepted', 'Test')->id;
        $track = $m->saveTrack($owner, $release, 5, null, $recording->id, 1, 1, null, 'Test');
        $placement = $m->addRelationshipClaim($owner, $release, 6, ['kind' => 'track_placement', 'track_id' => $track->id, 'asserted_recording_id' => $recording->id, 'asserted_medium_no' => 1, 'asserted_position' => 1], 'Test');
        $m->addEvidence($owner, $release, 7, $placement, $source, 'Synthetic track', 'supports', 'Test');
        $placementId = $p->verify($owner, $placement, 'accepted', 'Test')->id;
        $releaseEndpoint = '/releases/'.$release->id.'/listening';
        $firstRelease = $p->createDraft($owner, $release, [$releaseTitleId, $releaseBillingId, $placementId], 2);
        $this->publish($p, $owner, $firstRelease);
        $this->getJson($releaseEndpoint)->assertOk()->assertJsonCount(0, 'links');
        $releaseUrl = 'https://example.invalid/release/a';
        $releaseClaim = $m->addMetadataClaim($owner, $release, 8, 'listening_links', [['provider' => 'synthetic', 'url' => $releaseUrl, 'provider_target_id' => 'a']], 'Test');
        $m->addEvidence($owner, $release, 9, $releaseClaim, $source, 'Exact synthetic release destination', 'supports', 'Test');
        $releaseLinkId = $p->verify($owner, $releaseClaim, 'accepted', 'Test')->id;
        $this->publish($p, $owner, $p->createDraft($owner, $release, [$releaseTitleId, $releaseBillingId, $placementId, $releaseLinkId], 2), $firstRelease->id);
        $this->getJson($releaseEndpoint)->assertOk()->assertJsonPath('links.0.url', $releaseUrl)->assertJsonCount(1, 'links');
        $this->getJson($endpoint)->assertOk()->assertJsonPath('links.0.url', $url)->assertJsonPath('releases.0.id', $release->id)->assertJsonCount(1, 'links');
        $this->get('/releases/'.$release->id)->assertOk()->assertDontSee($releaseUrl);
        DB::enableQueryLog();
        try {
            $relatedDto = $catalog->listening('recordings', $recording->id);
            $relatedCount = count(DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        fwrite(STDERR, sprintf("Listening query count (one related release): %d\n", $relatedCount));
        $this->assertNotNull($relatedDto);
        $this->assertCount(1, $relatedDto['releases']);
        $this->assertLessThanOrEqual(300, $relatedCount);
        config(['catalog.synthetic_listening' => false]);
        $this->getJson($endpoint)->assertNotFound();
        $this->getJson($releaseEndpoint)->assertNotFound();
        config(['catalog.synthetic_listening' => true]);
        $m->addEvidence($owner, $recording, $m->sequence($recording), $claim, $source, 'Synthetic dispute', 'disputes', 'Test');
        $this->getJson($endpoint)->assertNotFound();
        $this->assertFalse($p->verificationState($claim)['current']);
        try {
            $p->verify($owner, $claim, 'accepted', 'Test disputed destination');
            $this->fail('Disputed listening claim accepted.');
        } catch (DomainException) {
            $this->assertTrue(true);
        }
        $p->recordRights($owner, $source, 'external_link', 'denied', 'Synthetic revocation', 'Test only', $right->id);
        $this->getJson($endpoint)->assertNotFound();
        $this->get('/recordings/'.$recording->id)->assertNotFound();
        $this->getJson($releaseEndpoint)->assertNotFound();
        $replacement = $p->createDraft($owner, $recording, [$titleVerification->id, $billingVerification->id], 2);
        $this->publish($p, $owner, $replacement, $revision->id);
        $this->assertSame('superseded', $revision->events()->reorder('sequence', 'desc')->firstOrFail()->action);
        $this->getJson($endpoint)->assertOk()->assertJsonCount(0, 'links');
    }

    private function publish(PublicationService $p, User $owner, CatalogRevision $revision, ?int $active = null): void
    {
        $p->transition($owner, $revision, 'submitted', 'Test', 0);
        $p->transition($owner, $revision, 'accepted', 'Test', 1);
        $p->transition($owner, $revision, 'published', 'Test', 2, $active);
    }
}
