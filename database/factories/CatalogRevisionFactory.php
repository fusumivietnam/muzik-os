<?php

namespace Database\Factories;

use App\Models\Artist;
use App\Models\CatalogRevision;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CatalogRevision>
 */
class CatalogRevisionFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'artist_id' => Artist::factory(),
            'revision_no' => 1,
            'created_by' => User::factory(),
            'payload' => ['schema' => 1, 'fields' => ['display_name' => 'Synthetic draft'], 'credits' => []],
            'content_sha256' => str_repeat('0', 64),
            'created_at' => now(),
        ];
    }
}
