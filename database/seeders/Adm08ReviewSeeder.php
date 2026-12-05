<?php

namespace Database\Seeders;

use App\Models\Artist;
use App\Models\Recording;
use App\Models\Release;
use App\Models\Source;
use App\Models\User;
use App\Services\Catalog\CatalogMutationService;
use App\Services\Catalog\CatalogTransaction;
use App\Services\Catalog\PublicationService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

class Adm08ReviewSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local') || getenv('MUZIK_ADM08_CONTAINER') !== '1'
            || config('database.default') !== 'pgsql'
            || config('database.connections.pgsql.host') !== 'db'
            || config('database.connections.pgsql.database') !== 'muzik_adm08'
            || config('database.connections.pgsql.url') !== null) {
            throw new RuntimeException('Dedicated ADM-08 container database required.');
        }

        $credentialFile = getenv('MUZIK_ADM08_CREDENTIAL_FILE');
        if (! is_string($credentialFile) || $credentialFile !== '/tmp/muzik-adm08-credentials' || file_exists($credentialFile)) {
            throw new RuntimeException('Dedicated fresh credential file required.');
        }

        $passwords = CatalogTransaction::run(function () {
            if (User::query()->exists() || Artist::query()->exists() || Release::query()->exists()
                || Recording::query()->exists() || Source::query()->exists()) {
                throw new RuntimeException('Review fixtures require an empty catalog and users.');
            }

            $accounts = [];
            $passwords = [];
            foreach (['owner', 'editor', 'reviewer', 'publisher'] as $role) {
                $passwords[$role] = Str::random(48);
                $accounts[$role] = User::factory()->create([
                    'name' => 'SYNTHETIC '.$role,
                    'email' => $role.'@example.invalid',
                    'catalog_role' => $role,
                    'password' => $passwords[$role],
                ]);
            }

            $owner = $accounts['owner'];
            $m = app(CatalogMutationService::class);
            $p = app(PublicationService::class);
            $artist = Artist::factory()->create(['display_name' => 'SYNTHETIC — Nghệ sĩ trùng tên']);
            Artist::factory()->create(['display_name' => $artist->display_name]);
            Artist::factory()->create(['display_name' => 'SYNTHETIC — '.str_repeat('Tên tiếng Việt rất dài ', 7)]);
            $release = Release::factory()->create(['title' => 'SYNTHETIC — Release', 'release_year' => 2024]);
            $recording = Recording::factory()->create(['title' => 'SYNTHETIC — Recording']);
            $source = Source::factory()->create(['title' => 'SYNTHETIC — Review source']);
            foreach (['reference_metadata', 'factual_extraction'] as $scope) {
                $p->recordRights($owner, $source, $scope, 'allowed', 'SYNTHETIC ONLY', 'ADM-08 fixture');
            }
            $m->addAlias($owner, $artist, 0, 'SYNTHETIC — Alias', 'ADM-08 fixture');
            $m->addBilling($owner, $release, 0, $artist->id, 1, 'ADM-08 fixture');
            $m->saveTrack($owner, $release, 1, null, $recording->id, 1, 1, null, 'ADM-08 fixture');
            $m->saveTrack($owner, $release, 2, null, $recording->id, 1, 3, null, 'ADM-08 fixture');
            $claim = $m->addMetadataClaim($owner, $artist, 1, 'display_name', $artist->display_name, 'ADM-08 fixture');
            $m->addEvidence($owner, $artist, 2, $claim, $source, 'SYNTHETIC entry', 'supports', 'ADM-08 fixture');
            $verification = $p->verify($accounts['reviewer'], $claim, 'accepted', 'ADM-08 fixture');
            $p->createDraft($owner, $artist, [$verification->id], 2);

            return $passwords;
        });

        $previousUmask = umask(0077);
        try {
            $handle = fopen($credentialFile, 'x');
            if ($handle === false) {
                throw new RuntimeException('Could not create local review credentials file.');
            }
            try {
                foreach ($passwords as $role => $password) {
                    fwrite($handle, $role.'@example.invalid: '.$password.PHP_EOL);
                }
            } finally {
                fclose($handle);
            }
        } finally {
            umask($previousUmask);
        }
    }
}
