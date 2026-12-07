<?php

namespace Tests\Feature\Catalog;

use App\Models\Artist;
use App\Models\Evidence;
use App\Models\MetadataClaim;
use App\Models\Source;
use App\Models\User;
use App\Services\Catalog\PublicationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
        $source = Source::factory()->create(['title' => 'Synthetic source']);
        $service = app(PublicationService::class);
        foreach (['reference_metadata', 'factual_extraction'] as $scope) {
            $service->recordRights($owner, $source, $scope, 'allowed', 'Synthetic decision', 'Test only');
        }
        $claim = MetadataClaim::factory()->for($artist)->create(['field' => 'display_name', 'asserted_value' => 'Synthetic 100% artist']);
        Evidence::factory()->for($source)->create(['credit_id' => null, 'metadata_claim_id' => $claim->id]);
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
            ->where('record.citations.0.title', 'Synthetic source')
            ->missing('record.citations.0.locator')
            ->missing('record.citations.0.source_id'));
        $this->get('/search?q=100%25')->assertOk()->assertInertia(fn (Assert $page) => $page->has('items', 1));
        $this->get('/search?q=working')->assertOk()->assertInertia(fn (Assert $page) => $page->has('items', 0));
        $this->get('/search?q=_')->assertOk()->assertInertia(fn (Assert $page) => $page->has('items', 0));
        $this->getJson('/search?q=synthetic&cursor=invalid')->assertUnprocessable();
        $service->transition($owner, $revision, 'withdrawn', 'Synthetic withdrawal', 3);
        $this->get($url)->assertNotFound();
        $this->get('/search?q=synthetic')->assertOk()->assertInertia(fn (Assert $page) => $page->has('items', 0));
    }
}
