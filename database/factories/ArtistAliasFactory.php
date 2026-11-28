<?php

namespace Database\Factories;

use App\Models\Artist;
use App\Models\ArtistAlias;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ArtistAlias>
 */
class ArtistAliasFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'artist_id' => Artist::factory(),
            'name' => 'Synthetic Alias',
        ];
    }
}
