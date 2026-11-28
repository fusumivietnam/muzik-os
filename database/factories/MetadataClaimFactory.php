<?php

namespace Database\Factories;

use App\Models\Artist;
use App\Models\MetadataClaim;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MetadataClaim>
 */
class MetadataClaimFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'artist_id' => Artist::factory(),
            'release_id' => null,
            'recording_id' => null,
            'field' => 'display_name',
            'asserted_value' => 'Synthetic assertion',
        ];
    }
}
