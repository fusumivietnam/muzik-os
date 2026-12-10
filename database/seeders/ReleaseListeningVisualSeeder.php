<?php

namespace Database\Seeders;

use App\Models\CatalogRevision;
use App\Models\Source;
use App\Models\User;
use App\Services\Catalog\CatalogMutationService;
use App\Services\Catalog\CatalogTransaction;
use App\Services\Catalog\PublicationService;
use Illuminate\Database\Seeder;
use RuntimeException;

class ReleaseListeningVisualSeeder extends Seeder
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
            $owner = User::query()->where('email', 'visual-owner@example.invalid')->sole();
            $source = Source::query()->where('title', 'SYNTHETIC public citation')->sole();
            $active = CatalogRevision::query()->whereNotNull('release_id')->sole();
            $release = $active->release()->firstOrFail();
            $p = app(PublicationService::class);
            $m = app(CatalogMutationService::class);
            $claim = $m->addMetadataClaim($owner, $release, $m->sequence($release), 'listening_links', [
                ['provider' => 'synthetic', 'url' => 'https://example.invalid/release/visual', 'provider_target_id' => 'visual'],
            ], 'Synthetic release listening assertion');
            $m->addEvidence($owner, $release, $m->sequence($release), $claim, $source, 'Exact synthetic release destination', 'supports', 'Synthetic evidence');
            $ids = [];
            foreach ($active->verifications()->get() as $verification) {
                $ids[] = $verification->id;
            }
            $ids[] = $p->verify($owner, $claim, 'accepted', 'Synthetic review')->id;
            $revision = $p->createDraft($owner, $release, $ids, 2);
            $p->transition($owner, $revision, 'submitted', 'Synthetic submit', 0);
            $p->transition($owner, $revision, 'accepted', 'Synthetic acceptance', 1);
            $p->transition($owner, $revision, 'published', 'Synthetic publish', 2, $active->id);
        });
    }
}
