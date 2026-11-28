<?php

namespace Database\Factories;

use App\Models\CreditRole;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CreditRole>
 */
class CreditRoleFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => 'synthetic_'.fake()->unique()->numberBetween(1, 999999999),
            'label' => 'Synthetic role',
        ];
    }
}
