<?php

namespace Database\Seeders;

use App\Models\Artist;
use App\Models\CatalogRevision;
use App\Models\Recording;
use App\Models\Release;
use App\Models\Source;
use App\Models\User;
use App\Services\Catalog\CatalogMutationService;
use App\Services\Catalog\CatalogTransaction;
use App\Services\Catalog\PublicationService;
use Illuminate\Database\Seeder;
use RuntimeException;

class PublicDiscoveryVisualSeeder extends Seeder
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
            if (CatalogRevision::query()->exists()) {
                throw new RuntimeException('Public visual fixtures require an unpublished catalog.');
            }

            $owner = User::query()->where('email', 'visual-owner@example.invalid')->firstOrFail();
            $source = Source::factory()->create(['title' => 'SYNTHETIC public citation']);
            $p = app(PublicationService::class);
            $m = app(CatalogMutationService::class);
            foreach (['reference_metadata', 'factual_extraction'] as $scope) {
                $p->recordRights($owner, $source, $scope, 'allowed', 'Synthetic test decision', 'Test only');
            }

            $artist = Artist::factory()->create();
            $recording = Recording::factory()->create();
            $release = Release::factory()->create();
            $verify = function (Artist|Recording|Release $entity, string $value) use ($m, $p, $owner, $source): int {
                $claim = $m->addMetadataClaim($owner, $entity, $m->sequence($entity), $entity instanceof Artist ? 'display_name' : 'title', $value, 'Synthetic assertion');
                $m->addEvidence($owner, $entity, $m->sequence($entity), $claim, $source, 'Synthetic entry', 'supports', 'Synthetic evidence');

                return $p->verify($owner, $claim, 'accepted', 'Synthetic review')->id;
            };
            $publish = function (CatalogRevision $revision) use ($p, $owner): void {
                $p->transition($owner, $revision, 'submitted', 'Synthetic submit', 0);
                $p->transition($owner, $revision, 'accepted', 'Synthetic acceptance', 1);
                $p->transition($owner, $revision, 'published', 'Synthetic publish', 2);
            };

            $name = $verify($artist, 'SYNTHETIC public — '.str_repeat('Tên tiếng Việt rất dài ', 6).'Artist');
            $publish($p->createDraft($owner, $artist, [$name]));
            $publish($p->createDraft($owner, $recording, [$verify($recording, 'SYNTHETIC public recording')]));
            $publish($p->createDraft($owner, $release, [$verify($release, 'SYNTHETIC public release')]));
        });
    }
}
