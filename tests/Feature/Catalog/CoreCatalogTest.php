<?php

namespace Tests\Feature\Catalog;

use App\Models\Artist;
use App\Models\ArtistAlias;
use App\Models\Recording;
use App\Models\Release;
use App\Models\Track;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CoreCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_cat_01_recording_reuse_and_ordered_track_placements(): void
    {
        $first = Release::factory()->create();
        $second = Release::factory()->create();
        $recording = Recording::factory()->create();
        $other = Recording::factory()->create();

        Track::factory()->for($first)->for($recording)->create(['medium_no' => 2]);
        Track::factory()->for($first)->for($other)->create(['position' => 2]);
        $track = Track::factory()->for($first)->for($recording)->create();
        Track::factory()->for($second)->for($recording)->create();

        $this->assertSame($recording->id, $track->recording->id);
        $this->assertSame($first->id, $track->release->id);
        $this->assertSame([$recording->id, $other->id, $recording->id], $first->tracks()->get()->pluck('recording_id')->all());
        $this->assertEqualsCanonicalizing([$first->id, $second->id], $recording->tracks()->get()->pluck('release_id')->unique()->values()->all());
        $this->assertSame(3, $recording->tracks()->count());

        $this->assertRejected(fn () => Track::factory()->for($first)->for($other)->create(), '23505');
    }

    public function test_cat_02_names_and_aliases_do_not_define_identity(): void
    {
        $a = Artist::factory()->create(['display_name' => 'An Linh']);
        $b = Artist::factory()->create(['display_name' => 'An Linh']);
        $this->assertNotSame($a->id, $b->id);
        $first = ArtistAlias::factory()->for($a)->create(['name' => 'Án Linh']);
        ArtistAlias::factory()->for($b)->create(['name' => 'Án Linh']);
        $this->assertSame($a->id, $first->artist->id);
        $this->assertSame('Án Linh', $a->aliases()->sole()->name);
        $this->assertSame(2, ArtistAlias::query()->count());
        $this->assertRejected(fn () => ArtistAlias::factory()->for($a)->create(['name' => 'Án Linh']), '23505');

        $one = Recording::factory()->create(['title' => 'First Light']);
        $two = Recording::factory()->create(['title' => 'First Light']);
        $this->assertNotSame($one->id, $two->id);
        $this->assertRejected(fn () => Artist::factory()->create(['display_name' => " \t"]), '23514');
        $this->assertRejected(fn () => Release::factory()->create(['title' => '']), '23514');
        $this->assertRejected(fn () => Recording::factory()->create(['title' => ' ']), '23514');
        $this->assertRejected(fn () => ArtistAlias::factory()->for($a)->create(['name' => ' ']), '23514');
    }

    public function test_cat_03_artist_billing_order_and_foreign_keys(): void
    {
        $first = Artist::factory()->create();
        $second = Artist::factory()->create();
        $release = Release::factory()->create();
        $recording = Recording::factory()->create();

        $release->artists()->attach($second->id, ['position' => 2]);
        $release->artists()->attach($first->id, ['position' => 1]);
        $recording->artists()->attach($second->id, ['position' => 2]);
        $recording->artists()->attach($first->id, ['position' => 1]);

        $this->assertSame([$first->id, $second->id], $release->artists()->get()->modelKeys());
        $this->assertSame([$first->id, $second->id], $recording->artists()->get()->modelKeys());
        $this->assertSame($release->id, $first->releases()->sole()->id);
        $this->assertSame($recording->id, $first->recordings()->sole()->id);

        $third = Artist::factory()->create();
        $this->assertRejected(fn () => $release->artists()->attach($first->id, ['position' => 3]), '23505');
        $this->assertRejected(fn () => $release->artists()->attach($third->id, ['position' => 1]), '23505');
        $this->assertRejected(fn () => $recording->artists()->attach($first->id, ['position' => 3]), '23505');
        $this->assertRejected(fn () => $recording->artists()->attach($third->id, ['position' => 1]), '23505');
        $this->assertRejected(fn () => $release->artists()->attach($third->id, ['position' => 0]), '23514');
        $this->assertRejected(fn () => $recording->artists()->attach($third->id, ['position' => -1]), '23514');
        $this->assertRejected(fn () => $release->artists()->attach(0, ['position' => 3]), '23503');
        $this->assertRejected(fn () => Track::factory()->for($release)->create(['recording_id' => 0]), '23503');
    }

    public function test_cat_04_unknown_and_partial_dates_and_numeric_constraints(): void
    {
        $unknown = Release::factory()->create();
        $this->assertNull($unknown->fresh()->release_year);
        $this->assertNull($unknown->fresh()->release_month);
        $this->assertNull($unknown->fresh()->release_day);
        $this->assertNull(Recording::factory()->create()->fresh()->duration_ms);

        $year = Release::factory()->create(['release_year' => 2024]);
        $this->assertSame(2024, $year->fresh()->release_year);
        $this->assertNull($year->fresh()->release_month);
        $month = Release::factory()->create(['release_year' => 2024, 'release_month' => 2]);
        $this->assertSame(2, $month->fresh()->release_month);
        $this->assertNull($month->fresh()->release_day);
        $leap = Release::factory()->create(['release_year' => 2024, 'release_month' => 2, 'release_day' => 29]);
        $this->assertSame(29, $leap->fresh()->release_day);

        foreach ([
            ['release_month' => 2],
            ['release_year' => 2024, 'release_day' => 1],
            ['release_year' => 2023, 'release_month' => 2, 'release_day' => 29],
            ['release_year' => 2024, 'release_month' => 4, 'release_day' => 31],
            ['release_year' => 2024, 'release_month' => 13],
            ['release_year' => 0],
            ['release_year' => 10000],
            ['release_year' => 2024, 'release_month' => 1, 'release_day' => 0],
        ] as $date) {
            $this->assertRejected(fn () => Release::factory()->create($date), '23514');
        }

        $this->assertRejected(fn () => Recording::factory()->create(['duration_ms' => -1]), '23514');
        $this->assertRejected(fn () => Recording::factory()->create(['duration_ms' => 0]), '23514');
        $this->assertRejected(fn () => Track::factory()->create(['position' => 0]), '23514');
        $this->assertRejected(fn () => Track::factory()->create(['medium_no' => -1]), '23514');
    }

    public function test_cat_05_working_catalog_is_hidden_and_referenced_deletion_is_restricted(): void
    {
        $this->assertDatabaseCount('artists', 0);
        $this->assertDatabaseCount('releases', 0);
        $this->assertDatabaseCount('recordings', 0);
        $artist = Artist::factory()->create();
        $release = Release::factory()->create();
        $recording = Recording::factory()->create();
        $release->artists()->attach($artist->id, ['position' => 1]);
        Track::factory()->for($release)->for($recording)->create();

        $this->get('/artists')->assertOk()->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page->has('items', 0));
        $this->get('/artists/'.$artist->id)->assertNotFound();
        $this->get('/releases')->assertOk()->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page->has('items', 0));
        $this->get('/releases/'.$release->id)->assertNotFound();
        $this->get('/recordings')->assertOk()->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page->has('items', 0));
        $this->get('/recordings/'.$recording->id)->assertNotFound();
        $this->assertRejected(fn () => $artist->delete(), '23001');
        $this->assertRejected(fn () => $release->delete(), '23001');
        $this->assertRejected(fn () => $recording->delete(), '23001');
        $this->assertDatabaseHas('artists', ['id' => $artist->id]);
        $this->assertDatabaseHas('releases', ['id' => $release->id]);
        $this->assertDatabaseHas('recordings', ['id' => $recording->id]);
    }

    public function test_cat_06_invalid_reorder_rolls_back_the_entire_transaction(): void
    {
        $release = Release::factory()->create();
        $first = Track::factory()->for($release)->create();
        $second = Track::factory()->for($release)->create(['position' => 2]);

        $this->assertRejected(function () use ($first, $second): void {
            $first->update(['position' => 3]);
            $second->update(['position' => 3]);
        }, '23505');

        $this->assertSame(1, $first->fresh()->position);
        $this->assertSame(2, $second->fresh()->position);

        $a = Artist::factory()->create();
        $b = Artist::factory()->create();
        $release->artists()->attach($a->id, ['position' => 1]);
        $release->artists()->attach($b->id, ['position' => 2]);

        $this->assertRejected(function () use ($release, $a, $b): void {
            $release->artists()->updateExistingPivot($a->id, ['position' => 3]);
            $release->artists()->updateExistingPivot($b->id, ['position' => 3]);
        }, '23505');

        $this->assertDatabaseHas('artist_release', ['release_id' => $release->id, 'artist_id' => $a->id, 'position' => 1]);
        $this->assertDatabaseHas('artist_release', ['release_id' => $release->id, 'artist_id' => $b->id, 'position' => 2]);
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
