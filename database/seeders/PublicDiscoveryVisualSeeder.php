<?php

namespace Database\Seeders;

use App\Models\Artist;
use App\Models\CatalogRevision;
use App\Models\Credit;
use App\Models\CreditRole;
use App\Models\Evidence;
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
            $relationship = function (Artist|Recording|Release $entity, array $assertion) use ($m, $p, $owner, $source): int {
                $claim = $m->addRelationshipClaim($owner, $entity, $m->sequence($entity), $assertion, 'Synthetic relationship');
                $m->addEvidence($owner, $entity, $m->sequence($entity), $claim, $source, 'Synthetic relationship', 'supports', 'Synthetic evidence');

                return $p->verify($owner, $claim, 'accepted', 'Synthetic review')->id;
            };
            $alias = $m->addAlias($owner, $artist, $m->sequence($artist), 'SYNTHETIC public alias', 'Visual fixture');
            $aliasId = $relationship($artist, ['kind' => 'alias', 'artist_alias_id' => $alias->id, 'asserted_alias' => $alias->name]);
            $publish($p->createDraft($owner, $artist, [$name, $aliasId], 2));

            $recordingName = $verify($recording, 'SYNTHETIC public recording');
            $m->addBilling($owner, $recording, $m->sequence($recording), $artist->id, 1, 'Visual fixture');
            $recordingBilling = $relationship($recording, ['kind' => 'recording_billing', 'billed_artist_id' => $artist->id, 'asserted_position' => 1]);
            $role = CreditRole::factory()->create(['code' => 'synthetic_performer']);
            $credit = Credit::factory()->for($artist)->for($recording)->create(['credit_role_id' => $role->id]);
            Evidence::factory()->for($source)->for($credit)->create();
            $creditId = $p->verify($owner, $credit, 'accepted', 'Synthetic review')->id;
            $p->recordRights($owner, $source, 'external_link', 'allowed', 'Synthetic decision', 'Test only');
            $link = $m->addMetadataClaim($owner, $recording, $m->sequence($recording), 'listening_links', [
                ['provider' => 'synthetic', 'url' => 'https://example.invalid/recording/visual', 'provider_target_id' => 'visual'],
            ], 'Synthetic listening assertion');
            $m->addEvidence($owner, $recording, $m->sequence($recording), $link, $source, 'Exact synthetic destination', 'supports', 'Synthetic evidence');
            $linkId = $p->verify($owner, $link, 'accepted', 'Synthetic review')->id;
            $publish($p->createDraft($owner, $recording, [$recordingName, $recordingBilling, $creditId, $linkId], 2));

            $releaseName = $verify($release, 'SYNTHETIC public release');
            $m->addBilling($owner, $release, $m->sequence($release), $artist->id, 1, 'Visual fixture');
            $releaseBilling = $relationship($release, ['kind' => 'release_billing', 'billed_artist_id' => $artist->id, 'asserted_position' => 1]);
            $verifications = [$releaseName, $releaseBilling];
            foreach ([1, 3] as $position) {
                $track = $m->saveTrack($owner, $release, $m->sequence($release), null, $recording->id, 1, $position, null, 'Visual fixture');
                $verifications[] = $relationship($release, ['kind' => 'track_placement', 'track_id' => $track->id, 'asserted_recording_id' => $recording->id, 'asserted_medium_no' => 1, 'asserted_position' => $position]);
            }
            $publish($p->createDraft($owner, $release, $verifications, 2));
        });
    }
}
