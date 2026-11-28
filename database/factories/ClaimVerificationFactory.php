<?php

namespace Database\Factories;

use App\Models\ClaimVerification;
use App\Models\MetadataClaim;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ClaimVerification>
 */
class ClaimVerificationFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'metadata_claim_id' => MetadataClaim::factory(),
            'reviewer_id' => User::factory(),
            'decision' => 'rejected',
            'reason' => 'Synthetic rejected verification',
            'claim_snapshot' => ['schema' => 1],
            'evidence_snapshot' => [],
            'evidence_digest' => str_repeat('0', 64),
            'decided_at' => now(),
        ];
    }
}
