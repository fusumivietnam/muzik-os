<?php

namespace Database\Factories;

use App\Models\Credit;
use App\Models\Evidence;
use App\Models\Source;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Evidence>
 */
class EvidenceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'source_id' => Source::factory(),
            'credit_id' => Credit::factory(),
            'metadata_claim_id' => null,
            'locator' => 'Synthetic entry 01',
            'stance' => 'supports',
            'observed_on' => null,
            'credited_as' => null,
            'role_as_written' => null,
        ];
    }
}
