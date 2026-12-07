<?php

namespace Database\Seeders;

use App\Models\Artist;
use App\Models\Recording;
use App\Models\Release;
use App\Models\User;
use App\Services\Catalog\CatalogMutationService;
use App\Services\Catalog\CatalogTransaction;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class CatalogVisualSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('testing') || getenv('GITHUB_ACTIONS') !== 'true'
            || getenv('MUZIK_VISUAL_CI') !== '1'
            || config('database.default') !== 'pgsql'
            || config('database.connections.pgsql.host') !== '127.0.0.1'
            || config('database.connections.pgsql.database') !== 'muzik_test'
            || config('database.connections.pgsql.username') !== 'muzik_ci'
            || config('database.connections.pgsql.url') !== null) {
            throw new RuntimeException('Isolated visual CI database required.');
        }

        CatalogTransaction::run(function () {
            if (User::query()->exists() || Artist::query()->exists() || Release::query()->exists() || Recording::query()->exists()) {
                throw new RuntimeException('Visual fixtures require empty catalog and users.');
            }

            // Preserve the accepted visual fixture IDs independently of feature-test sequence usage.
            // PostgreSQL sequences are not rolled back with feature-test transactions.
            $fixtureIds = ['artists' => 124, 'releases' => 36, 'recordings' => 37, 'artist_aliases' => 12, 'tracks' => 23];
            foreach (array_keys($fixtureIds) as $table) {
                if (DB::table($table)->exists()) {
                    throw new RuntimeException('Visual fixture tables must be empty.');
                }
            }
            foreach ($fixtureIds as $table => $firstId) {
                DB::select('SELECT setval(pg_get_serial_sequence(?, ?), ?, false)', [$table, 'id', $firstId]);
            }

            $owner = User::factory()->create([
                'name' => 'SYNTHETIC owner',
                'email' => 'visual-owner@example.invalid',
                'catalog_role' => 'owner',
                'password' => 'synthetic-visual-ci-only',
            ]);
            foreach ([1440, 390, 320] as $width) {
                foreach (['light', 'dark'] as $theme) {
                    User::factory()->create([
                        'name' => 'SYNTHETIC owner',
                        'email' => 'visual-'.$width.'-'.$theme.'@example.invalid',
                        'catalog_role' => 'owner',
                        'password' => 'synthetic-visual-ci-only',
                    ]);
                }
            }
            $artist = Artist::factory()->create(['display_name' => 'SYNTHETIC — Nghệ sĩ trùng tên']);
            Artist::factory()->create(['display_name' => $artist->display_name]);
            Artist::factory()->create(['display_name' => 'SYNTHETIC — '.str_repeat('Tên tiếng Việt rất dài ', 7)]);
            $release = Release::factory()->create(['title' => 'SYNTHETIC — Release', 'release_year' => 2024]);
            $recording = Recording::factory()->create(['title' => 'SYNTHETIC — Recording']);
            $m = app(CatalogMutationService::class);
            $m->addAlias($owner, $artist, 0, 'SYNTHETIC — Alias', 'Visual fixture');
            $m->addBilling($owner, $release, 0, $artist->id, 1, 'Visual fixture');
            $m->saveTrack($owner, $release, 1, null, $recording->id, 1, 1, null, 'Visual fixture');
            $m->saveTrack($owner, $release, 2, null, $recording->id, 1, 3, null, 'Visual fixture');
            $m->addBilling($owner, $recording, 0, $artist->id, 1, 'Visual fixture');
        });
    }
}
