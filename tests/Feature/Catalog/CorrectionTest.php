<?php

namespace Tests\Feature\Catalog;

use App\Models\Artist;
use App\Models\CatalogRevision;
use App\Models\CorrectionProposal;
use App\Models\Evidence;
use App\Models\MetadataClaim;
use App\Models\Source;
use App\Models\User;
use App\Services\Catalog\PublicationService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CorrectionTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{User, Artist, CatalogRevision} */
    private function publishedArtist(): array
    {
        $owner = User::factory()->create(['catalog_role' => 'owner']);
        $artist = Artist::factory()->create();
        $source = Source::factory()->create(['title' => 'Synthetic correction source']);
        $service = app(PublicationService::class);
        foreach (['reference_metadata', 'factual_extraction'] as $scope) {
            $service->recordRights($owner, $source, $scope, 'allowed', 'Synthetic decision', 'Test only');
        }
        $claim = MetadataClaim::factory()->for($artist)->create(['field' => 'display_name', 'asserted_value' => 'Synthetic published name']);
        Evidence::factory()->for($source)->create(['credit_id' => null, 'metadata_claim_id' => $claim->id]);
        $verification = $service->verify($owner, $claim, 'accepted', 'Synthetic verification');
        $revision = $service->createDraft($owner, $artist, [$verification->id]);
        $service->transition($owner, $revision, 'submitted', 'Synthetic submit', 0);
        $service->transition($owner, $revision, 'accepted', 'Synthetic review', 1);
        $service->transition($owner, $revision, 'published', 'Synthetic publish', 2);

        return [$owner, $artist, $revision];
    }

    /** @return array<string, mixed> */
    private function command(string $context): array
    {
        return [
            'context' => $context,
            'category' => 'display_name',
            'proposed_value' => 'Synthetic proposed name',
            'explanation' => 'Synthetic explanation',
            'evidence_reference' => 'https://example.invalid/correction',
        ];
    }

    private function context(string $url): string
    {
        $response = $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('corrections/form')
            ->where('form.fields.display_name', 'Synthetic published name')
            ->missing('form.revision_id')
            ->has('form.context'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

        $this->withCookie((string) config('session.cookie'), session()->getId())->withCredentials();

        return (string) $response->viewData('page')['props']['form']['context'];
    }

    public function test_intake_is_disabled_by_default_and_ineligible_targets_are_hidden(): void
    {
        [, $artist] = $this->publishedArtist();
        $base = '/artists/'.$artist->id;
        $this->get($base)->assertOk()->assertInertia(fn (Assert $page) => $page->where('correctionEnabled', false));
        $this->getJson($base.'/corrections/new')->assertNotFound();
        $this->postJson($base.'/corrections', $this->command('invalid'))->assertNotFound();
        config(['catalog.synthetic_corrections' => true]);
        $unpublished = Artist::factory()->create();
        $this->getJson('/artists/'.$unpublished->id.'/corrections/new')->assertNotFound()->assertExactJson(['message' => 'Not found.']);
        $this->getJson('/artists/999999999/corrections/new')->assertNotFound()->assertExactJson(['message' => 'Not found.']);
        $this->assertDatabaseCount('correction_proposals', 0);
    }

    public function test_submission_and_review_leave_catalog_history_unchanged(): void
    {
        [$owner, $artist, $revision] = $this->publishedArtist();
        config(['catalog.synthetic_corrections' => true]);
        $base = '/artists/'.$artist->id;
        $tables = ['artists', 'metadata_claims', 'evidence', 'sources', 'source_rights', 'claim_verifications', 'catalog_revisions', 'catalog_revision_events', 'catalog_mutation_events'];
        $before = [];
        foreach ($tables as $table) {
            $before[$table] = DB::table($table)->orderBy('id')->get()->toJson();
        }
        $context = $this->context($base.'/corrections/new');
        $this->postJson($base.'/corrections', $this->command($context))->assertStatus(303)->assertRedirect($base);
        $proposal = CorrectionProposal::query()->sole();
        $this->assertSame($revision->id, $proposal->submitted_revision_id);
        $this->assertSame('Synthetic proposed name', $proposal->proposed_value);
        $this->get($base)->assertOk()->assertDontSee('Synthetic explanation')->assertDontSee('Synthetic proposed name');
        $review = '/admin/corrections/'.$proposal->id;
        $this->getJson($review)->assertUnauthorized();
        foreach (['editor', 'publisher', null] as $role) {
            $this->actingAs(User::factory()->create(['catalog_role' => $role]))->getJson($review)->assertForbidden();
        }
        $reviewer = User::factory()->create(['catalog_role' => 'reviewer']);
        $this->actingAs($reviewer)->get('/admin/corrections')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('items', 1)
            ->where('items.0.status', 'pending')
            ->missing('items.0.explanation')
            ->missing('items.0.evidence_reference'));
        $detail = $this->get($review)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('correction.stale', false)
            ->where('correction.sequence', 0)
            ->where('correction.submitted.display_name', 'Synthetic published name')
            ->missing('correction.payload'));
        $this->withCookie((string) config('session.cookie'), session()->getId())->withCredentials();
        $command = [
            'context' => $detail->viewData('page')['props']['correction']['context'],
            'expected_sequence' => 0,
            'decision' => 'accepted',
            'reason' => 'Synthetic review reason',
        ];
        $this->postJson($review.'/decision', $command)->assertStatus(303)->assertRedirect($review);
        $this->postJson($review.'/decision', $command)->assertConflict();
        $this->assertDatabaseCount('correction_review_events', 1);
        $this->assertDatabaseHas('correction_review_events', ['proposal_id' => $proposal->id, 'actor_id' => $reviewer->id, 'reviewed_revision_id' => $revision->id, 'decision' => 'accepted']);
        foreach ($tables as $table) {
            $this->assertSame($before[$table], DB::table($table)->orderBy('id')->get()->toJson(), $table);
        }
        $this->actingAs($owner)->get($review)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('correction.sequence', 1)
            ->where('correction.event.decision', 'accepted')
            ->where('correction.context', null));
    }

    public function test_invalid_input_expired_context_and_rate_limit_do_not_create_proposals(): void
    {
        [, $artist] = $this->publishedArtist();
        config(['catalog.synthetic_corrections' => true]);
        $base = '/artists/'.$artist->id.'/corrections';
        $context = $this->context($base.'/new');
        $command = $this->command($context);
        $this->postJson($base, $command + ['actor_id' => 1])->assertUnprocessable();
        $this->postJson($base, array_replace($command, ['proposed_value' => 'Synthetic published name']))->assertUnprocessable();
        $this->postJson($base, array_replace($command, ['category' => 'duration_ms']))->assertUnprocessable();
        $this->postJson($base, array_replace($command, ['context' => 'invalid']))->assertConflict();
        $this->travel(31)->minutes();
        $this->postJson($base, $command)->assertConflict();
        $this->travelBack();
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.22']);
        for ($i = 0; $i < 5; $i++) {
            $this->postJson($base, $command + ['actor_id' => 1])->assertUnprocessable();
        }
        $this->postJson($base, $command)->assertTooManyRequests();
        $this->assertDatabaseCount('correction_proposals', 0);
    }

    public function test_withdrawn_revision_can_only_be_rejected_after_refreshed_review(): void
    {
        [$owner, $artist, $revision] = $this->publishedArtist();
        config(['catalog.synthetic_corrections' => true]);
        $base = '/artists/'.$artist->id.'/corrections';
        $context = $this->context($base.'/new');
        $this->postJson($base, $this->command($context))->assertStatus(303);
        $proposal = CorrectionProposal::query()->sole();
        $review = '/admin/corrections/'.$proposal->id;
        $this->actingAs($owner);
        $old = $this->get($review)->assertOk()->viewData('page')['props']['correction']['context'];
        $this->withCookie((string) config('session.cookie'), session()->getId())->withCredentials();
        app(PublicationService::class)->transition($owner, $revision, 'withdrawn', 'Synthetic withdrawal', 3);
        $command = ['context' => $old, 'expected_sequence' => 0, 'decision' => 'rejected', 'reason' => 'Synthetic stale review'];
        $this->postJson($review.'/decision', $command)->assertConflict();
        $response = $this->get($review)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('correction.stale', true)
            ->where('correction.current', null));
        $this->withCookie((string) config('session.cookie'), session()->getId())->withCredentials();
        $command['context'] = $response->viewData('page')['props']['correction']['context'];
        $this->postJson($review.'/decision', array_replace($command, ['decision' => 'accepted']))->assertConflict();
        $this->postJson($review.'/decision', $command)->assertStatus(303);
        $this->assertDatabaseHas('correction_review_events', ['proposal_id' => $proposal->id, 'decision' => 'rejected', 'reviewed_revision_id' => null]);
    }

    public function test_proposal_history_cannot_be_updated_or_deleted(): void
    {
        [, $artist] = $this->publishedArtist();
        config(['catalog.synthetic_corrections' => true]);
        $base = '/artists/'.$artist->id.'/corrections';
        $this->postJson($base, $this->command($this->context($base.'/new')))->assertStatus(303);
        $proposal = CorrectionProposal::query()->sole();
        foreach ([
            fn () => DB::table('correction_proposals')->where('id', $proposal->id)->update(['explanation' => 'Changed']),
            fn () => DB::table('correction_proposals')->where('id', $proposal->id)->delete(),
        ] as $operation) {
            try {
                DB::transaction($operation);
                $this->fail('Immutable history was changed.');
            } catch (QueryException $error) {
                $this->assertSame('23514', $error->errorInfo[0]);
            }
        }
        $this->assertDatabaseHas('correction_proposals', ['id' => $proposal->id, 'explanation' => 'Synthetic explanation']);
    }
}
