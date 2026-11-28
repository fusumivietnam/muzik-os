<?php

namespace Database\Factories;

use App\Models\Recording;
use App\Models\Release;
use App\Models\Track;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Track>
 */
class TrackFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'release_id' => Release::factory(),
            'recording_id' => Recording::factory(),
            'medium_no' => 1,
            'position' => 1,
            'display_title' => null,
        ];
    }
}
