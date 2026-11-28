<?php

namespace Database\Factories;

use App\Models\Source;
use App\Models\SourceRight;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SourceRight>
 */
class SourceRightFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'source_id' => Source::factory(),
            'use_scope' => 'reference_metadata',
            'decision' => 'denied',
            'decision_reference' => 'Synthetic decision; not real permission',
            'decided_at' => now(),
            'valid_until' => null,
        ];
    }
}
