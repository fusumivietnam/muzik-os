<?php

namespace Tests\Feature\Catalog;

use App\Models\Artist;
use App\Models\Credit;
use App\Models\CreditRole;
use App\Models\Evidence;
use App\Models\MetadataClaim;
use App\Models\Recording;
use App\Models\Release;
use App\Models\Source;
use App\Models\SourceRight;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class MusicProvenanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_prov_01_credit_identity_and_reciprocal_relationships(): void
    {
        $artist = Artist::factory()->create();
        $recording = Recording::factory()->create();
        $release = Release::factory()->create();
        $producer = CreditRole::factory()->create(['code' => 'producer']);
        $engineer = CreditRole::factory()->create(['code' => 'engineer']);
        $credit = Credit::factory()->for($artist)->for($producer)->for($recording)->create();
        Credit::factory()->for($artist)->for($engineer)->for($recording)->create();
        Credit::factory()->for($artist)->for($producer)->create(['recording_id' => null, 'release_id' => $release->id]);

        $this->assertSame($artist->id, $credit->artist->id);
        $this->assertSame($producer->id, $credit->creditRole->id);
        $this->assertSame($recording->id, $credit->recording->id);
        $this->assertTrue($artist->credits()->whereKey($credit->id)->exists());
        $this->assertTrue($recording->credits()->whereKey($credit->id)->exists());
        $this->assertSame(2, $recording->credits()->count());
        $this->assertSame(1, $release->credits()->count());
        $this->assertSame(2, $producer->credits()->count());
        $this->assertRejected(fn () => Credit::factory()->for($artist)->for($producer)->for($recording)->create(), '23505');
        $this->assertRejected(fn () => Credit::factory()->for($artist)->for($producer)->create(['recording_id' => null, 'release_id' => $release->id]), '23505');

        $billed = Artist::factory()->create();
        $recording->artists()->attach($billed->id, ['position' => 1]);
        $this->assertSame(0, $billed->credits()->count());
    }

    public function test_prov_02_evidence_is_claim_specific_and_never_implies_verification(): void
    {
        $credit = Credit::factory()->create();
        $other = Credit::factory()->create();
        $source = Source::factory()->create();
        $second = Source::factory()->create();

        $this->assertSame('unverified', $credit->evidenceSummary());
        $evidence = Evidence::factory()->for($source)->for($credit)->create();
        Evidence::factory()->for($source)->for($other)->create(['locator' => 'Synthetic entry 02', 'stance' => 'mentions']);
        $this->assertSame($credit->id, $evidence->credit->id);
        $this->assertSame($source->id, $evidence->source->id);
        $this->assertSame(2, $source->evidence()->count());
        $this->assertSame('supported', $credit->evidenceSummary());
        $this->assertSame('unverified', $other->evidenceSummary());
        $this->assertRejected(fn () => Evidence::factory()->for($source)->for($credit)->create(), '23505');
        Evidence::factory()->for($second)->for($credit)->create();
        $this->assertSame('supported', $credit->evidenceSummary());
        Evidence::factory()->for($second)->for($credit)->create(['stance' => 'disputes']);
        $this->assertSame('disputed', $credit->evidenceSummary());
    }

    public function test_prov_03_typed_metadata_claims_preserve_conflicting_values(): void
    {
        $release = Release::factory()->create();
        $first = MetadataClaim::factory()->create(['artist_id' => null, 'release_id' => $release->id, 'field' => 'release_date', 'asserted_value' => ['year' => 2024]]);
        $second = MetadataClaim::factory()->create(['artist_id' => null, 'release_id' => $release->id, 'field' => 'release_date', 'asserted_value' => ['year' => 2025, 'month' => 2, 'day' => 1]]);
        Evidence::factory()->create(['credit_id' => null, 'metadata_claim_id' => $first->id]);
        Evidence::factory()->create(['credit_id' => null, 'metadata_claim_id' => $second->id, 'stance' => 'disputes']);

        $this->assertSame(2, $release->metadataClaims()->count());
        $this->assertSame(['year' => 2024], $first->fresh()->asserted_value);
        $this->assertSame('supported', $first->evidenceSummary());
        $this->assertSame('disputed', $second->evidenceSummary());
        $this->assertNull($release->fresh()->release_year);
        $this->assertRejected(fn () => MetadataClaim::factory()->create(['artist_id' => null, 'release_id' => $release->id, 'field' => 'release_date', 'asserted_value' => ['year' => 2024]]), '23505');

        foreach ([['year' => 2023, 'month' => 2, 'day' => 29], ['year' => 2024, 'day' => 1], ['year' => '2024'], ['year' => 2024, 'month' => null], ['year' => 2024, 'extra' => 1], ['year' => 2024, 'month' => 13], ['year' => 0], []] as $value) {
            $this->assertRejected(fn () => MetadataClaim::factory()->create(['artist_id' => null, 'release_id' => $release->id, 'field' => 'release_date', 'asserted_value' => $value]), '23514');
        }

        $recording = Recording::factory()->create();
        $duration = MetadataClaim::factory()->create(['artist_id' => null, 'recording_id' => $recording->id, 'field' => 'duration_ms', 'asserted_value' => 123000]);
        $this->assertSame(123000, $duration->fresh()->asserted_value);
        foreach ([-1, 0, 1.5, '123', 2147483648] as $value) {
            $this->assertRejected(fn () => MetadataClaim::factory()->create(['artist_id' => null, 'recording_id' => $recording->id, 'field' => 'duration_ms', 'asserted_value' => $value]), '23514');
        }
        $this->assertRejected(fn () => MetadataClaim::factory()->create(['field' => 'duration_ms', 'asserted_value' => 123]), '23514');
        $this->assertRejected(fn () => MetadataClaim::factory()->create(['asserted_value' => ' ']), '23514');
    }

    public function test_prov_04_database_rejects_invalid_targets_and_orphans(): void
    {
        $credit = Credit::factory()->create();
        $release = Release::factory()->create();
        $claim = MetadataClaim::factory()->create();
        $source = Source::factory()->create();
        $this->assertRejected(fn () => Credit::factory()->create(['recording_id' => null]), '23514');
        $this->assertRejected(fn () => Credit::factory()->create(['release_id' => $release->id]), '23514');
        $this->assertRejected(fn () => Credit::factory()->create(['artist_id' => 0]), '23503');
        $this->assertRejected(fn () => Credit::factory()->create(['credit_role_id' => 0]), '23503');
        $this->assertRejected(fn () => Credit::factory()->create(['recording_id' => 0]), '23503');
        $this->assertRejected(fn () => MetadataClaim::factory()->create(['artist_id' => null]), '23514');
        $this->assertRejected(fn () => MetadataClaim::factory()->create(['release_id' => $release->id]), '23514');
        $this->assertRejected(fn () => Evidence::factory()->create(['credit_id' => null]), '23514');
        $this->assertRejected(fn () => Evidence::factory()->for($credit)->create(['metadata_claim_id' => $claim->id]), '23514');
        $this->assertRejected(fn () => Evidence::factory()->create(['source_id' => 0]), '23503');
        $this->assertRejected(fn () => Evidence::factory()->create(['credit_id' => 0]), '23503');
        $this->assertRejected(fn () => Evidence::factory()->create(['locator' => ' ']), '23514');
        $this->assertRejected(fn () => Evidence::factory()->create(['stance' => 'verified']), '23514');
        $this->assertRejected(fn () => Evidence::factory()->create(['credit_id' => null, 'metadata_claim_id' => $claim->id, 'credited_as' => 'Synthetic']), '23514');
        $this->assertRejected(fn () => CreditRole::factory()->create(['code' => 'Invalid Role']), '23514');

        Evidence::factory()->for($credit)->for($source)->create();
        Evidence::factory()->for($source)->create(['credit_id' => null, 'metadata_claim_id' => $claim->id]);
        $this->assertRejected(fn () => $credit->delete(), '23001');
        $this->assertRejected(fn () => $claim->delete(), '23001');
        $this->assertRejected(fn () => $source->delete(), '23001');
        $this->assertDatabaseHas('credits', ['id' => $credit->id]);
        $this->assertDatabaseCount('evidence', 2);
    }

    public function test_prov_05_recorded_rights_are_scope_specific_and_conservative(): void
    {
        $source = Source::factory()->create();
        $credit = Credit::factory()->create();
        Evidence::factory()->for($source)->for($credit)->create();
        $at = now();
        $this->assertFalse($source->hasUnambiguousRecordedAllowance('reference_metadata', $at));
        SourceRight::factory()->for($source)->create(['decision' => 'allowed', 'decided_at' => $at->copy()->subDay()]);
        $this->assertTrue($source->hasUnambiguousRecordedAllowance('reference_metadata', $at));
        $this->assertFalse($source->hasUnambiguousRecordedAllowance('factual_extraction', $at));
        $this->assertFalse($source->hasUnambiguousRecordedAllowance('quotation', $at));
        $this->assertFalse($source->hasUnambiguousRecordedAllowance('artwork', $at));
        SourceRight::factory()->for($source)->create(['decided_at' => $at->copy()->subHour()]);
        $this->assertFalse($source->hasUnambiguousRecordedAllowance('reference_metadata', $at));

        $expired = Source::factory()->create();
        SourceRight::factory()->for($expired)->create(['decision' => 'allowed', 'decided_at' => $at->copy()->subDays(2), 'valid_until' => $at->copy()->subDay()]);
        $this->assertFalse($expired->hasUnambiguousRecordedAllowance('reference_metadata', $at));
        $denied = Source::factory()->create();
        SourceRight::factory()->for($denied)->create(['decided_at' => $at->copy()->subDay()]);
        $this->assertFalse($denied->hasUnambiguousRecordedAllowance('reference_metadata', $at));
        $this->assertSame('supported', $credit->evidenceSummary());
        $this->assertRejected(fn () => SourceRight::factory()->create(['decision' => 'unknown']), '23514');
        $this->assertRejected(fn () => SourceRight::factory()->create(['decision_reference' => ' ']), '23514');
    }

    public function test_prov_06_unpublished_provenance_stays_internal_and_never_fetches_sources(): void
    {
        Http::preventStrayRequests();
        foreach (['credit_roles', 'credits', 'metadata_claims', 'sources', 'evidence', 'source_rights'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }

        $source = Source::factory()->create(['reference_uri' => 'https://example.invalid/synthetic']);
        Evidence::factory()->for($source)->create();
        $this->get('/credits')->assertNotFound();
        $this->get('/sources')->assertNotFound();
        $this->get('/evidence')->assertNotFound();
        $this->get('/recordings')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->has('items', 0));
        Http::assertNothingSent();
    }

    private function assertRejected(Closure $operation, string $sqlState): void
    {
        try {
            DB::transaction($operation);
            $this->fail('Expected PostgreSQL to reject the invalid write.');
        } catch (QueryException $exception) {
            $this->assertSame($sqlState, $exception->errorInfo[0]);
        }
    }
}
