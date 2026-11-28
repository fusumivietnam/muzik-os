<?php

namespace Database\Factories;

use App\Models\Source;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Source>
 */
class SourceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => 'Synthetic source',
            'kind' => null,
            'publisher' => null,
            'reference_uri' => null,
            'reference_date' => null,
        ];
    }
}
