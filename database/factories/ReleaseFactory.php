<?php

namespace Database\Factories;

use App\Models\Release;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Release>
 */
class ReleaseFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => 'Synthetic Release',
            'release_type' => null,
            'release_year' => null,
            'release_month' => null,
            'release_day' => null,
        ];
    }
}
