<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $proposal_id
 * @property int $sequence
 * @property string $decision
 * @property int $actor_id
 * @property string $reason
 * @property int|null $reviewed_revision_id
 * @property CarbonImmutable $occurred_at
 */
#[Fillable(['proposal_id', 'sequence', 'decision', 'actor_id', 'reason', 'reviewed_revision_id', 'occurred_at'])]
class CorrectionReviewEvent extends Model
{
    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<CorrectionProposal, $this> */
    public function proposal(): BelongsTo
    {
        return $this->belongsTo(CorrectionProposal::class, 'proposal_id');
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /** @return BelongsTo<CatalogRevision, $this> */
    public function reviewedRevision(): BelongsTo
    {
        return $this->belongsTo(CatalogRevision::class, 'reviewed_revision_id');
    }
}
