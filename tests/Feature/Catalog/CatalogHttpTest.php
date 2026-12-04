<?php

namespace Tests\Feature\Catalog;

use App\Models\Artist;
use App\Models\CatalogMutationEvent;
use App\Models\CatalogRevision;
use App\Models\CreditRole;
use App\Models\MetadataClaim;
use App\Models\Recording;
use App\Models\Release;
use App\Models\Source;
use App\Models\User;
use App\Services\Catalog\PublicationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CatalogHttpTest extends TestCase
{
    use RefreshDatabase;

    public function test_adm_01_all_catalog_endpoints_deny_unauthorized_sessions(): void
    {
        $artist = Artist::factory()->create();
        $base = '/admin/catalog/artists';
        $detail = $base.'/'.$artist->id;
        $endpoints = [
            ['GET', '/admin/catalog'],
            ['GET', $detail],
            ['GET', '/admin/catalog/lookup/artists?q=Synthetic'],
            ['POST', $base],
            ['PATCH', $detail],
            ['POST', $detail.'/relationships/alias'],
            ['POST', $detail.'/provenance/metadata-claim'],
            ['POST', $detail.'/verification'],
            ['POST', $detail.'/revisions'],
            ['POST', $detail.'/revisions/1/transition'],
        ];

        foreach ($endpoints as [$method, $url]) {
            $this->json($method, $url)->assertUnauthorized();
        }
        foreach ([User::factory()->create(), User::factory()->unverified()->create(['catalog_role' => 'owner'])] as $user) {
            $this->actingAs($user);
            foreach ($endpoints as [$method, $url]) {
                $this->json($method, $url)->assertForbidden();
            }
        }
    }

    public function test_adm_01_internal_capabilities_match_each_role(): void
    {
        $artist = Artist::factory()->create();
        $url = '/admin/catalog/artists/'.$artist->id;

        foreach ([
            'editor' => [true, false, false],
            'reviewer' => [false, true, false],
            'publisher' => [false, false, true],
            'owner' => [true, true, true],
        ] as $role => [$edit, $review, $publish]) {
            $this->actingAs(User::factory()->create(['catalog_role' => $role]));
            $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
                ->where('canEdit', $edit)
                ->where('canReview', $review)
                ->where('canPublish', $publish));
            if (! $edit) {
                $this->patchJson($url, [])->assertForbidden();
                $this->postJson($url.'/relationships/alias', [])->assertForbidden();
                $this->postJson($url.'/provenance/metadata-claim', [])->assertForbidden();
                $this->postJson($url.'/revisions', [])->assertForbidden();
            }
            if (! $review) {
                $this->postJson($url.'/verification', [])->assertForbidden();
            }
            foreach (['submitted' => $edit, 'accepted' => $review, 'rejected' => $review, 'published' => $publish, 'withdrawn' => $publish] as $action => $allowed) {
                if (! $allowed) {
                    $this->postJson($url.'/revisions/1/transition', ['action' => $action, 'expected' => 0, 'expected_active_revision' => null, 'reason' => 'Synthetic test'])->assertForbidden();
                }
            }
        }
        $this->assertSame(0, CatalogMutationEvent::query()->count());
        $this->assertSame(0, CatalogRevision::query()->count());
    }

    public function test_adm_07_internal_catalog_authorization_and_metadata(): void
    {
        $this->get('/admin/catalog')->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get('/admin/catalog')->assertForbidden();
        $reviewer = User::factory()->create(['catalog_role' => 'reviewer']);
        $this->actingAs($reviewer)->get('/admin/catalog')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('catalog/index')->where('canEdit', false));
        $this->post('/admin/catalog/artists', ['metadata' => ['display_name' => 'Synthetic'], 'reason' => 'Test'])->assertForbidden();
        $editor = User::factory()->create(['catalog_role' => 'editor']);
        $this->actingAs($editor)->post('/admin/catalog/artists', ['metadata' => ['display_name' => 'Synthetic artist'], 'reason' => 'Test'])->assertRedirect();
        $artist = Artist::query()->firstOrFail();
        $url = '/admin/catalog/artists/'.$artist->id;
        $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->component('catalog/show')->where('sequence', 1)->where('working.metadata.display_name', 'Synthetic artist'));
        $this->patch($url, ['metadata' => ['display_name' => 'Synthetic updated'], 'expected' => 1, 'reason' => 'Test'])->assertRedirect();
        $this->patchJson($url, ['metadata' => ['display_name' => 'Stale'], 'expected' => 1, 'reason' => 'Test'])->assertConflict();
        $this->assertSame('Synthetic updated', $artist->fresh()->display_name);
    }

    public function test_adm_07_catalog_index_search_is_paginated_for_viewers(): void
    {
        Artist::factory()->count(26)->create(['display_name' => 'Synthetic paginated artist']);
        $reviewer = User::factory()->create(['catalog_role' => 'reviewer']);

        $this->actingAs($reviewer)
            ->get('/admin/catalog/artists?q=Synthetic%20paginated')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('catalog/index')
                ->where('q', 'Synthetic paginated')
                ->where('records.total', 26)
                ->where('records.per_page', 25)
                ->has('records.data', 25)
                ->where('records.data.0.name', 'Synthetic paginated artist')
                ->where('records.data.0.sequence', 0)
                ->where('records.data.0.has_current_verification', false)
                ->where('records.data.0.has_eligible_publication', false));
    }

    public function test_adm_07_focused_relationship_names_are_target_scoped_and_keep_stable_ids(): void
    {
        $editor = User::factory()->create(['catalog_role' => 'editor']);
        $artist = Artist::factory()->create(['display_name' => 'Synthetic same name']);
        $other = Artist::factory()->create(['display_name' => 'Synthetic same name']);
        $release = Release::factory()->create();
        $recording = Recording::factory()->create(['title' => 'Synthetic recording']);
        $unrelated = Recording::factory()->create(['title' => 'Synthetic unrelated recording']);
        $url = '/admin/catalog/releases/'.$release->id;

        $this->actingAs($editor);
        $this->postJson($url.'/relationships/billing', ['expected' => 0, 'reason' => 'Synthetic billing', 'artist_id' => $artist->id, 'position' => 1])->assertRedirect();
        $this->postJson($url.'/relationships/track', ['expected' => 1, 'reason' => 'Synthetic track', 'recording_id' => $recording->id, 'medium_no' => 1, 'position' => 1])->assertRedirect();
        $this->postJson($url.'/relationships/track', ['expected' => 2, 'reason' => 'Synthetic repeat', 'recording_id' => $recording->id, 'medium_no' => 1, 'position' => 3])->assertRedirect();

        $this->actingAs(User::factory()->create(['catalog_role' => 'reviewer']))->get($url)->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canEdit', false)
                ->where('sequence', 3)
                ->has('artistNames', 1)
                ->where('artistNames.'.$artist->id, 'Synthetic same name')
                ->missing('artistNames.'.$other->id)
                ->has('recordingNames', 1)
                ->where('recordingNames.'.$recording->id, 'Synthetic recording')
                ->missing('recordingNames.'.$unrelated->id)
                ->where('working.billing.0.artist_id', $artist->id)
                ->has('working.tracks', 2)
                ->where('working.tracks.0.recording_id', $recording->id)
                ->where('working.tracks.1.recording_id', $recording->id)
                ->missing('working.artistNames')
                ->missing('working.recordingNames'));

        $this->assertSame(3, CatalogMutationEvent::query()->where('release_id', $release->id)->count());
    }

    public function test_adm_07_catalog_index_accepts_stable_id_search(): void
    {
        $artist = Artist::factory()->create(['display_name' => 'Synthetic target']);
        Artist::factory()->create(['display_name' => 'Synthetic other']);
        $reviewer = User::factory()->create(['catalog_role' => 'reviewer']);

        $this->actingAs($reviewer)
            ->get('/admin/catalog/artists?q='.$artist->id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('records.total', 1)
                ->where('records.data.0.id', $artist->id));

        $this->get('/admin/catalog/artists?q=999999999999999999999999999999')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('records.total', 0));
    }

    public function test_adm_06_competing_editors_cannot_overwrite_a_committed_command(): void
    {
        $first = User::factory()->create(['catalog_role' => 'editor']);
        $second = User::factory()->create(['catalog_role' => 'editor']);
        $artist = Artist::factory()->create(['display_name' => 'Synthetic original']);
        $url = '/admin/catalog/artists/'.$artist->id;

        foreach ([$first, $second] as $editor) {
            $this->actingAs($editor)->get($url)->assertInertia(fn (Assert $page) => $page
                ->where('sequence', 0)
                ->where('working.metadata.display_name', 'Synthetic original'));
        }

        $this->actingAs($first)->patchJson($url, [
            'metadata' => ['display_name' => 'Synthetic winning edit'],
            'expected' => 0,
            'reason' => 'First editor',
        ])->assertRedirect();

        $this->actingAs($second)->patchJson($url, [
            'metadata' => ['display_name' => 'Synthetic stale edit'],
            'expected' => 0,
            'reason' => 'Second editor',
        ])->assertConflict();

        $this->assertSame('Synthetic winning edit', $artist->fresh()->display_name);
        $events = CatalogMutationEvent::query()->where('artist_id', $artist->id)->get();
        $this->assertCount(1, $events);
        $event = $events->sole();
        $this->assertSame(1, $event->sequence);
        $this->assertSame($first->id, $event->actor_id);
        $this->assertSame('First editor', $event->reason);
        $this->assertSame('Synthetic original', $event->before_snapshot['metadata']['display_name']);
        $this->assertSame('Synthetic winning edit', $event->after_snapshot['metadata']['display_name']);
        $this->get($url)->assertInertia(fn (Assert $page) => $page
            ->where('sequence', 1)
            ->where('working.metadata.display_name', 'Synthetic winning edit'));
    }

    public function test_adm_07_browser_conflict_has_safe_recovery_instructions(): void
    {
        $editor = User::factory()->create(['catalog_role' => 'editor']);
        $artist = Artist::factory()->create(['display_name' => 'Synthetic original']);
        $url = '/admin/catalog/artists/'.$artist->id;

        $this->actingAs($editor)->patch($url, [
            'metadata' => ['display_name' => 'Synthetic current'],
            'expected' => 0,
            'reason' => 'Test',
        ])->assertRedirect();

        $this->withHeader('X-Inertia', 'true')->patch($url, [
            'metadata' => ['display_name' => 'Synthetic private draft'],
            'expected' => 0,
            'reason' => 'Test',
        ])->assertConflict()
            ->assertSee('No changes were saved.')
            ->assertSee(route('catalog.show', ['type' => 'artists', 'id' => $artist->id]))
            ->assertDontSee('Synthetic private draft')
            ->assertHeaderMissing('X-Inertia-Location');

        $this->assertSame('Synthetic current', $artist->fresh()->display_name);
        $this->assertSame(1, CatalogMutationEvent::query()->where('artist_id', $artist->id)->count());
    }

    public function test_adm_07_history_is_internal_and_target_scoped(): void
    {
        $editor = User::factory()->create(['catalog_role' => 'editor']);
        $this->actingAs($editor)->post('/admin/catalog/artists', ['metadata' => ['display_name' => 'Synthetic A'], 'reason' => 'Created A'])->assertRedirect();
        $artist = Artist::query()->firstOrFail();
        $url = '/admin/catalog/artists/'.$artist->id;
        $this->post('/admin/catalog/artists', ['metadata' => ['display_name' => 'Synthetic B'], 'reason' => 'Created B'])->assertRedirect();
        $this->patch($url, ['metadata' => ['display_name' => 'Synthetic updated'], 'expected' => 1, 'reason' => 'Updated A'])->assertRedirect();

        $this->actingAs(User::factory()->create(['catalog_role' => 'reviewer']))->get($url)->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('catalog/show')
                ->has('history', 2)
                ->where('history.0.sequence', 2)
                ->where('history.0.actor_id', $editor->id)
                ->where('history.0.reason', 'Updated A')
                ->where('history.0.changed_sections', ['metadata'])
                ->where('history.1.reason', 'Created A')
                ->where('history.1.changed_sections', ['metadata'])
                ->missing('history.0.before_snapshot')
                ->missing('history.0.after_snapshot'));
        $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
    }

    public function test_adm_07_provenance_commands_are_authorized_and_target_scoped(): void
    {
        $editor = User::factory()->create(['catalog_role' => 'editor']);
        $artist = Artist::factory()->create();
        $other = Artist::factory()->create();
        $source = Source::factory()->create();
        $base = '/admin/catalog/artists/'.$artist->id.'/provenance/';
        $input = ['field' => 'display_name', 'value' => 'Synthetic assertion', 'expected' => 0, 'reason' => 'Test'];
        $this->actingAs(User::factory()->create(['catalog_role' => 'reviewer']))->postJson($base.'metadata-claim', $input)->assertForbidden();
        $this->actingAs($editor)->postJson($base.'metadata-claim', $input)->assertRedirect();
        $this->postJson($base.'metadata-claim', $input)->assertConflict();
        $claim = MetadataClaim::query()->firstOrFail();
        $this->assertSame('Synthetic assertion', $claim->asserted_value);
        $evidence = ['claim_type' => 'metadata', 'claim_id' => $claim->id, 'source_id' => $source->id, 'locator' => 'Synthetic entry', 'stance' => 'supports', 'expected' => 0, 'reason' => 'Test'];
        $this->postJson('/admin/catalog/artists/'.$other->id.'/provenance/evidence', $evidence)->assertUnprocessable();
        $this->postJson($base.'evidence', $evidence)->assertConflict();
        $this->postJson($base.'evidence', array_replace($evidence, ['expected' => 1]))->assertRedirect();
        $this->assertSame(1, $claim->evidence()->count());
        $this->assertSame('supported', $claim->evidenceSummary());
        $this->assertSame(0, $claim->verifications()->count());

        $this->post('/admin/catalog/artists/'.$artist->id.'/relationships/alias', ['expected' => 2, 'reason' => 'Test', 'name' => 'Synthetic alias'])->assertRedirect();
        $alias = $artist->aliases()->firstOrFail();
        $relationship = ['kind' => 'alias', 'artist_alias_id' => $alias->id, 'asserted_alias' => $alias->name, 'expected' => 3, 'reason' => 'Test'];
        $this->postJson($base.'relationship-claim', $relationship)->assertRedirect();
        $this->postJson($base.'relationship-claim', array_replace($relationship, ['expected' => 4]))->assertUnprocessable();
        $this->postJson('/admin/catalog/artists/'.$other->id.'/provenance/relationship-claim', array_replace($relationship, ['expected' => 0]))->assertUnprocessable();
        $this->get('/admin/catalog/artists/'.$artist->id)->assertInertia(fn (Assert $page) => $page->where('sequence', 4)
            ->has('assertions', 2)
            ->where('history.0.changed_sections', ['provenance'])
            ->where('history.1.changed_sections', ['aliases'])
            ->where('history.2.changed_sections', ['provenance'])
            ->missing('history.0.after_snapshot')
            ->where('assertions.0.type', 'metadata')
            ->where('assertions.0.evidence_status', 'supported')
            ->where('assertions.0.latest_decision', null)
            ->where('assertions.0.evidence.0.locator', 'Synthetic entry')
            ->missing('assertions.0.evidence.0.source.reference_uri')
            ->where('assertions.1.type', 'relationship'));
        $this->actingAs(User::factory()->create(['catalog_role' => 'reviewer']))->get('/admin/catalog/artists/'.$other->id)
            ->assertInertia(fn (Assert $page) => $page->has('assertions', 0)->has('sources', 0));
    }

    public function test_adm_07_credit_and_partial_date_commands(): void
    {
        $editor = User::factory()->create(['catalog_role' => 'editor']);
        $artist = Artist::factory()->create();
        $release = Release::factory()->create();
        $role = CreditRole::factory()->create();
        $url = '/admin/catalog/releases/'.$release->id;
        $base = $url.'/provenance/';
        $this->actingAs($editor)->get($url)->assertInertia(fn (Assert $page) => $page
            ->has('creditRoles', 1)->where('creditRoles.0.id', $role->id));
        $this->postJson($base.'credit', ['artist_id' => $artist->id, 'credit_role_id' => $role->id, 'expected' => 0, 'reason' => 'Synthetic credit'])->assertRedirect();
        $date = ['field' => 'release_date', 'value' => ['year' => '2020', 'month' => '2', 'day' => null], 'expected' => 1, 'reason' => 'Synthetic partial date'];
        $this->postJson($base.'metadata-claim', $date)->assertRedirect();
        $this->postJson($base.'metadata-claim', array_replace($date, ['expected' => 2, 'value' => ['year' => 2020, 'month' => 2, 'day' => 30]]))->assertUnprocessable();
        $this->postJson($base.'metadata-claim', array_replace($date, ['expected' => 2, 'value' => ['year' => 2020, 'month' => null, 'day' => 1]]))->assertUnprocessable();
        $this->postJson($base.'metadata-claim', array_replace($date, ['expected' => 2, 'value' => ['year' => '2021', 'month' => null, 'day' => null]]))->assertRedirect();
        $this->get($url)->assertInertia(fn (Assert $page) => $page
            ->where('sequence', 3)
            ->where('assertions.0.value.year', 2020)
            ->where('assertions.0.value.month', 2)
            ->missing('assertions.0.value.day')
            ->where('assertions.1.value.year', 2021)
            ->missing('assertions.1.value.month')
            ->missing('assertions.1.value.day')
            ->where('assertions.2.type', 'credit')
            ->where('assertions.2.value.credit_role_id', $role->id));
        $this->actingAs(User::factory()->create(['catalog_role' => 'reviewer']))->get($url)
            ->assertInertia(fn (Assert $page) => $page->has('creditRoles', 0)->where('canEdit', false));
    }

    public function test_adm_07_verification_is_review_only_exact_and_stale_safe(): void
    {
        $editor = User::factory()->create(['catalog_role' => 'editor']);
        $reviewer = User::factory()->create(['catalog_role' => 'reviewer']);
        $artist = Artist::factory()->create();
        $other = Artist::factory()->create();
        $source = Source::factory()->create();
        $url = '/admin/catalog/artists/'.$artist->id;
        $this->actingAs($editor)->postJson($url.'/provenance/metadata-claim', ['field' => 'display_name', 'value' => 'Synthetic review', 'expected' => 0, 'reason' => 'Test'])->assertRedirect();
        $claim = MetadataClaim::query()->firstOrFail();
        $publication = app(PublicationService::class);
        $token = $publication->verificationState($claim)['token'];
        $input = ['claim_type' => 'metadata', 'claim_id' => $claim->id, 'decision' => 'accepted', 'reason' => 'Synthetic review', 'token' => $token];
        $this->postJson($url.'/verification', $input)->assertForbidden();
        $this->actingAs($reviewer)->postJson($url.'/verification', $input)->assertUnprocessable();
        $this->postJson('/admin/catalog/artists/'.$other->id.'/verification', $input)->assertNotFound();
        $this->actingAs($editor)->postJson($url.'/provenance/evidence', ['claim_type' => 'metadata', 'claim_id' => $claim->id, 'source_id' => $source->id, 'locator' => 'Synthetic', 'stance' => 'supports', 'expected' => 1, 'reason' => 'Test'])->assertRedirect();
        $this->actingAs($reviewer)->postJson($url.'/verification', $input)->assertConflict();
        $input['token'] = $publication->verificationState($claim)['token'];
        $this->postJson($url.'/verification', $input)->assertRedirect();
        $this->postJson($url.'/verification', $input)->assertConflict();
        $this->assertSame(1, $claim->verifications()->count());
        $this->get($url)->assertInertia(fn (Assert $page) => $page
            ->where('canReview', true)
            ->where('canEdit', false)
            ->where('assertions.0.latest_decision', 'accepted')
            ->where('assertions.0.verification.current', false)
            ->where('assertions.0.verification.rights_ready', false)
            ->where('published', null));
    }

    public function test_adm_07_revision_lifecycle_is_scoped_and_authorized(): void
    {
        $editor = User::factory()->create(['catalog_role' => 'editor']);
        $reviewer = User::factory()->create(['catalog_role' => 'reviewer']);
        $publisher = User::factory()->create(['catalog_role' => 'publisher']);
        $owner = User::factory()->create(['catalog_role' => 'owner']);
        $artist = Artist::factory()->create();
        $other = Artist::factory()->create();
        $source = Source::factory()->create();
        $publication = app(PublicationService::class);
        foreach (['reference_metadata', 'factual_extraction'] as $scope) {
            $publication->recordRights($owner, $source, $scope, 'allowed', 'Synthetic test only', 'Test');
        }
        $url = '/admin/catalog/artists/'.$artist->id;
        $this->actingAs($editor)->postJson($url.'/provenance/metadata-claim', ['field' => 'display_name', 'value' => 'Synthetic publication', 'expected' => 0, 'reason' => 'Test'])->assertRedirect();
        $claim = MetadataClaim::query()->firstOrFail();
        $this->postJson($url.'/provenance/evidence', ['claim_type' => 'metadata', 'claim_id' => $claim->id, 'source_id' => $source->id, 'locator' => 'Synthetic', 'stance' => 'supports', 'expected' => 1, 'reason' => 'Test'])->assertRedirect();
        $verification = $publication->verify($reviewer, $claim, 'accepted', 'Test');
        $indexUrl = '/admin/catalog/artists?q='.$artist->id;
        $this->get($indexUrl)->assertInertia(fn (Assert $page) => $page
            ->where('records.data.0.sequence', 2)
            ->where('records.data.0.has_current_verification', true)
            ->where('records.data.0.has_eligible_publication', false)
            ->missing('records.data.0.payload'));
        $manifest = ['verification_ids' => [$verification->id]];
        $this->actingAs($reviewer)->postJson($url.'/revisions', $manifest)->assertForbidden();
        $this->actingAs($editor)->postJson('/admin/catalog/artists/'.$other->id.'/revisions', $manifest)->assertUnprocessable();
        $this->postJson($url.'/revisions', $manifest)->assertRedirect();
        $revision = CatalogRevision::query()->firstOrFail();
        $this->assertSame(2, $revision->payload['schema']);
        $command = $url.'/revisions/'.$revision->id.'/transition';
        $input = ['action' => 'submitted', 'expected' => 0, 'expected_active_revision' => null, 'reason' => 'Test'];
        $this->postJson('/admin/catalog/artists/'.$other->id.'/revisions/'.$revision->id.'/transition', $input)->assertNotFound();
        $this->postJson($command, $input)->assertRedirect();
        $this->postJson($command, $input)->assertConflict();
        $accept = array_replace($input, ['action' => 'accepted', 'expected' => 1]);
        $this->postJson($command, $accept)->assertForbidden();
        $this->actingAs($reviewer)->postJson($command, $accept)->assertRedirect();
        $publish = array_replace($input, ['action' => 'published', 'expected' => 2]);
        $this->postJson($command, $publish)->assertForbidden();
        $this->actingAs($publisher)->postJson($command, array_replace($publish, ['expected_active_revision' => 999]))->assertConflict();
        $this->postJson($command, $publish)->assertRedirect();
        $this->get($url)->assertInertia(fn (Assert $page) => $page
            ->where('canPublish', true)
            ->where('canReview', false)
            ->where('revisions.0.status', 'published')
            ->where('revisions.0.sequence', 3)
            ->where('published.fields.display_name', 'Synthetic publication'));
        $this->get($indexUrl)->assertInertia(fn (Assert $page) => $page
            ->where('records.data.0.has_current_verification', true)
            ->where('records.data.0.has_eligible_publication', true));
        $this->postJson($command, array_replace($input, ['action' => 'withdrawn', 'expected' => 3]))->assertRedirect();
        $this->get($indexUrl)->assertInertia(fn (Assert $page) => $page
            ->where('records.data.0.has_current_verification', true)
            ->where('records.data.0.has_eligible_publication', false));
        $this->get($url)->assertInertia(fn (Assert $page) => $page
            ->where('revisions.0.status', 'withdrawn')->where('published', null));
    }

    public function test_adm_07_relationship_lookup_is_bounded_and_authorized(): void
    {
        $url = '/admin/catalog/lookup/artists';
        $this->getJson($url.'?q=Synthetic')->assertUnauthorized();
        $this->actingAs(User::factory()->create())->getJson($url.'?q=Synthetic')->assertForbidden();
        $this->actingAs(User::factory()->create(['catalog_role' => 'reviewer']))->getJson($url.'?q=Synthetic')->assertForbidden();
        $this->actingAs(User::factory()->create(['catalog_role' => 'editor']));
        $first = Artist::factory()->create(['display_name' => 'Synthetic duplicate']);
        $second = Artist::factory()->create(['display_name' => 'Synthetic duplicate']);
        Artist::factory()->count(25)->create(['display_name' => 'Synthetic duplicate']);
        $recording = Recording::factory()->create(['title' => 'Synthetic recording']);

        $this->getJson($url.'?q=duplicate')->assertOk()
            ->assertJsonCount(25, 'records')
            ->assertJsonPath('records.0', ['id' => $first->id, 'name' => 'Synthetic duplicate'])
            ->assertJsonPath('records.1.id', $second->id);
        $this->getJson($url.'?q='.$first->id)->assertOk()->assertJsonPath('records.0.id', $first->id);
        $this->getJson($url.'?q=')->assertUnprocessable();
        $this->getJson('/admin/catalog/lookup/recordings?q=Synthetic')->assertOk()
            ->assertJsonPath('records.0', ['id' => $recording->id, 'name' => 'Synthetic recording']);
        $this->getJson('/admin/catalog/lookup/releases?q=Synthetic')->assertNotFound();
    }

    public function test_adm_07_relationship_commands_validate_scope_and_sequence(): void
    {
        $editor = User::factory()->create(['catalog_role' => 'editor']);
        $artist = Artist::factory()->create();
        $release = Release::factory()->create();
        $url = '/admin/catalog/artists/'.$artist->id.'/relationships/alias';
        $this->actingAs($editor)->post($url, ['expected' => 0, 'reason' => 'Test', 'name' => 'Synthetic alias'])->assertRedirect();
        $this->postJson($url, ['expected' => 0, 'reason' => 'Test', 'name' => 'Stale'])->assertConflict();
        $this->postJson($url, ['expected' => 1, 'reason' => 'Test', 'name' => 'Synthetic alias'])->assertUnprocessable();
        $this->assertSame(1, $artist->aliases()->count());
        $this->postJson('/admin/catalog/releases/'.$release->id.'/relationships/alias', ['expected' => 0, 'reason' => 'Test', 'name' => 'Wrong target'])->assertNotFound();
        $billing = '/admin/catalog/releases/'.$release->id.'/relationships/billing';
        $this->postJson($billing, ['expected' => 0, 'reason' => 'Test', 'artist_id' => $artist->id, 'position' => 0])->assertUnprocessable();
        $this->post($billing, ['expected' => 0, 'reason' => 'Test', 'artist_id' => $artist->id, 'position' => 1])->assertRedirect();
        $this->assertSame(1, $release->artists()->count());
        $this->actingAs(User::factory()->create(['catalog_role' => 'reviewer']))->postJson($billing, ['expected' => 1, 'reason' => 'Test', 'artist_id' => $artist->id, 'position' => 2])->assertForbidden();
    }
}
