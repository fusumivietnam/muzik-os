<?php

namespace Tests\Feature\Catalog;

use App\Models\Artist;
use App\Models\Evidence;
use App\Models\MetadataClaim;
use App\Models\Source;
use App\Models\User;
use App\Services\Catalog\PublicationService;
use App\Services\Catalog\PublicCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PublicDiscoveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_browse_and_admin_remains_protected(): void
    {
        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page->component('discovery/index')->where('kind', 'home'));
        $this->get('/artists')->assertOk()->assertInertia(fn (Assert $page) => $page->component('discovery/index')->has('items', 0));
        $this->get('/admin/catalog')->assertRedirect(route('login'));
        $this->get('/artists/0')->assertNotFound();
    }

    public function test_only_eligible_snapshot_is_visible_and_withdrawal_hides_it(): void
    {
        $owner = User::factory()->create(['catalog_role' => 'owner']);
        $artist = Artist::factory()->create(['display_name' => 'Synthetic working name']);
        $source = Source::factory()->create(['title' => 'Synthetic source', 'reference_uri' => 'https://example.invalid/private-source']);
        $service = app(PublicationService::class);
        foreach (['reference_metadata', 'factual_extraction'] as $scope) {
            $service->recordRights($owner, $source, $scope, 'allowed', 'Synthetic decision', 'Test only');
        }
        $claim = MetadataClaim::factory()->for($artist)->create(['field' => 'display_name', 'asserted_value' => 'Synthetic 100% artist']);
        Evidence::factory()->for($source)->create(['credit_id' => null, 'metadata_claim_id' => $claim->id, 'locator' => 'Synthetic private locator']);
        $verification = $service->verify($owner, $claim, 'accepted', 'Synthetic verification');
        $revision = $service->createDraft($owner, $artist, [$verification->id]);
        $url = '/artists/'.$artist->id;
        $this->get($url)->assertNotFound();
        $service->transition($owner, $revision, 'submitted', 'Synthetic submit', 0);
        $service->transition($owner, $revision, 'accepted', 'Synthetic review', 1);
        $service->transition($owner, $revision, 'published', 'Synthetic publish', 2);
        $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('discovery/show')
            ->where('record.fields.display_name', 'Synthetic 100% artist')
            ->missing('record.payload')
            ->missing('record.revision_id')
            ->has('record.citations', 1)
            ->has('record.citations.0', 4)
            ->where('record.citations.0.assertion', ['type' => 'metadata', 'field' => 'display_name'])
            ->where('record.citations.0.title', 'Synthetic source')
            ->has('record.citations.0.publisher')
            ->has('record.citations.0.date')
            ->missing('record.citations.0.locator')
            ->missing('record.citations.0.source_id'))
            ->assertDontSee('https://example.invalid/private-source')
            ->assertDontSee('Synthetic private locator');
        $this->get('/search?q=100%25')->assertOk()->assertInertia(fn (Assert $page) => $page->has('items', 1));
        $this->get('/search?q=working')->assertOk()->assertInertia(fn (Assert $page) => $page->has('items', 0));
        $this->get('/search?q=_')->assertOk()->assertInertia(fn (Assert $page) => $page->has('items', 0));
        $this->getJson('/search?q=synthetic&cursor=invalid')->assertUnprocessable();
        $service->transition($owner, $revision, 'withdrawn', 'Synthetic withdrawal', 3);
        $this->get($url)->assertNotFound();
        $this->get('/search?q=synthetic')->assertOk()->assertInertia(fn (Assert $page) => $page->has('items', 0));
    }

    public function test_browse_continuation_is_bounded_and_bound_to_query_and_type(): void
    {
        $owner = User::factory()->create(['catalog_role' => 'owner']);
        $source = Source::factory()->create(['title' => 'Synthetic pagination source']);
        $service = app(PublicationService::class);
        foreach (['reference_metadata', 'factual_extraction'] as $scope) {
            $service->recordRights($owner, $source, $scope, 'allowed', 'Synthetic decision', 'Test only');
        }
        $ids = [];
        for ($i = 0; $i < 21; $i++) {
            $artist = Artist::factory()->create();
            $ids[] = $artist->id;
            $claim = MetadataClaim::factory()->for($artist)->create(['field' => 'display_name', 'asserted_value' => 'Synthetic same name']);
            Evidence::factory()->for($source)->create(['credit_id' => null, 'metadata_claim_id' => $claim->id]);
            $verification = $service->verify($owner, $claim, 'accepted', 'Synthetic verification');
            $revision = $service->createDraft($owner, $artist, [$verification->id]);
            $service->transition($owner, $revision, 'submitted', 'Synthetic submit', 0);
            $service->transition($owner, $revision, 'accepted', 'Synthetic review', 1);
            $service->transition($owner, $revision, 'published', 'Synthetic publish', 2);
        }
        $catalog = app(PublicCatalog::class);
        DB::enableQueryLog();
        try {
            $first = $catalog->browse('artists', 'Synthetic', null);
            $firstCount = count(DB::getQueryLog());
            DB::flushQueryLog();
            $single = $catalog->browse('artists', 'Synthetic', $first['next']);
            $singleCount = count(DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        fwrite(STDERR, sprintf("Public discovery query counts: 20 rows=%d; 1 row=%d\n", $firstCount, $singleCount));
        $this->assertGreaterThan(0, $singleCount);
        $this->assertLessThanOrEqual(20 * $singleCount, $firstCount);
        $this->assertLessThanOrEqual(262, $firstCount);
        $this->assertLessThanOrEqual(15, $singleCount);
        $this->assertCount(1, $single['items']);
        $this->assertSame(array_slice($ids, 0, 20), array_column($first['items'], 'id'));
        $this->assertNotNull($first['next']);
        $second = $catalog->browse('artists', 'Synthetic', $first['next']);
        $this->assertSame(array_slice($ids, 20), array_column($second['items'], 'id'));
        $this->assertNull($second['next']);
        $this->getJson('/artists?'.http_build_query(['q' => 'Different', 'cursor' => $first['next']]))->assertUnprocessable();
        $this->getJson('/releases?'.http_build_query(['q' => 'Synthetic', 'cursor' => $first['next']]))->assertUnprocessable();
    }

    public function test_ineligible_candidates_consume_the_scan_budget_without_leaking_results(): void
    {
        $owner = User::factory()->create(['catalog_role' => 'owner']);
        $source = Source::factory()->create(['title' => 'Synthetic candidate source']);
        $service = app(PublicationService::class);
        $reference = $service->recordRights($owner, $source, 'reference_metadata', 'allowed', 'Synthetic decision', 'Test only');
        $service->recordRights($owner, $source, 'factual_extraction', 'allowed', 'Synthetic decision', 'Test only');
        $ids = [];
        for ($i = 0; $i < 101; $i++) {
            $artist = Artist::factory()->create();
            $ids[] = $artist->id;
            $claim = MetadataClaim::factory()->for($artist)->create(['field' => 'display_name', 'asserted_value' => 'Synthetic candidate']);
            Evidence::factory()->for($source)->create(['credit_id' => null, 'metadata_claim_id' => $claim->id]);
            $verification = $service->verify($owner, $claim, 'accepted', 'Synthetic verification');
            $revision = $service->createDraft($owner, $artist, [$verification->id]);
            $service->transition($owner, $revision, 'submitted', 'Synthetic submit', 0);
            $service->transition($owner, $revision, 'accepted', 'Synthetic review', 1);
            $service->transition($owner, $revision, 'published', 'Synthetic publish', 2);
        }
        $service->recordRights($owner, $source, 'reference_metadata', 'denied', 'Synthetic revocation', 'Test only', $reference->id);
        $catalog = app(PublicCatalog::class);
        $first = $catalog->browse('artists', 'Synthetic candidate', null);
        $this->assertSame([], $first['items']);
        $this->assertNotNull($first['next']);
        $cursor = json_decode(Crypt::decryptString($first['next']), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame($ids[99], $cursor['after']);
        $second = $catalog->browse('artists', 'Synthetic candidate', $first['next']);
        $this->assertSame(['items' => [], 'next' => null], $second);
    }

    public function test_revoked_source_rights_hide_public_snapshot_and_citations(): void
    {
        $owner = User::factory()->create(['catalog_role' => 'owner']);
        $artist = Artist::factory()->create();
        $source = Source::factory()->create(['title' => 'Synthetic restricted source']);
        $service = app(PublicationService::class);
        $reference = $service->recordRights($owner, $source, 'reference_metadata', 'allowed', 'Synthetic decision', 'Test only');
        $service->recordRights($owner, $source, 'factual_extraction', 'allowed', 'Synthetic decision', 'Test only');
        $claim = MetadataClaim::factory()->for($artist)->create(['field' => 'display_name', 'asserted_value' => 'Synthetic revocable artist']);
        Evidence::factory()->for($source)->create(['credit_id' => null, 'metadata_claim_id' => $claim->id]);
        $verification = $service->verify($owner, $claim, 'accepted', 'Synthetic verification');
        $revision = $service->createDraft($owner, $artist, [$verification->id]);
        $service->transition($owner, $revision, 'submitted', 'Synthetic submit', 0);
        $service->transition($owner, $revision, 'accepted', 'Synthetic review', 1);
        $service->transition($owner, $revision, 'published', 'Synthetic publish', 2);
        $url = '/artists/'.$artist->id;
        $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->where('record.citations.0.title', 'Synthetic restricted source'));
        $service->recordRights($owner, $source, 'reference_metadata', 'denied', 'Synthetic revocation', 'Test only', $reference->id);
        $this->get($url)->assertNotFound();
        $this->get('/search?q=revocable')->assertOk()->assertInertia(fn (Assert $page) => $page->has('items', 0));
        $this->get('/artists')->assertOk()->assertInertia(fn (Assert $page) => $page->has('items', 0));
    }

    public function test_public_search_rejects_malformed_input_and_limits_requests(): void
    {
        $this->getJson('/search?q%5B%5D=synthetic')->assertUnprocessable();
        $this->getJson('/search?q='.str_repeat('a', 121))->assertUnprocessable();
        $this->getJson('/search?cursor='.str_repeat('a', 4097))->assertUnprocessable();
        $this->getJson('/search?cursor=invalid')->assertUnprocessable();
        $this->getJson('/search?q=%20&cursor=invalid')->assertUnprocessable();

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
        for ($i = 0; $i < 60; $i++) {
            $this->get('/')->assertOk();
        }
        $this->get('/')->assertTooManyRequests();
    }
}
