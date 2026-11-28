<?php

namespace Database\Factories;

use App\Models\CatalogRevision;
use App\Models\CatalogRevisionEvent;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CatalogRevisionEvent>
 */
class CatalogRevisionEventFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'revision_id' => CatalogRevision::factory(),
            'sequence' => 1,
            'action' => 'submitted',
            'actor_id' => User::factory(),
            'reason' => 'Synthetic submission',
            'occurred_at' => now(),
        ];
    }
}
