<?php

namespace Database\Factories;

use App\Models\ArtistAlias;
use App\Models\RelationshipClaim;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<RelationshipClaim> */
class RelationshipClaimFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'kind' => 'alias',
            'artist_alias_id' => ArtistAlias::factory(),
            'asserted_alias' => 'Synthetic asserted alias',
        ];
    }
}
