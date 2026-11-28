<?php

namespace Database\Factories;

use App\Models\Artist;
use App\Models\Credit;
use App\Models\CreditRole;
use App\Models\Recording;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Credit>
 */
class CreditFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'artist_id' => Artist::factory(),
            'credit_role_id' => CreditRole::factory(),
            'recording_id' => Recording::factory(),
            'release_id' => null,
        ];
    }
}
