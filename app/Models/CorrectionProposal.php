<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property int $submitted_revision_id
 * @property string $category
 * @property mixed $proposed_value
 * @property string $explanation
 * @property string|null $evidence_reference
 * @property CarbonImmutable $submitted_at
 */
#[Fillable(['submitted_revision_id', 'category', 'proposed_value', 'explanation', 'evidence_reference', 'submitted_at'])]
class CorrectionProposal extends Model
{
    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'proposed_value' => 'json',
            'submitted_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<CatalogRevision, $this> */
    public function submittedRevision(): BelongsTo
    {
        return $this->belongsTo(CatalogRevision::class, 'submitted_revision_id');
    }

    /** @return HasOne<CorrectionReviewEvent, $this> */
    public function reviewEvent(): HasOne
    {
        return $this->hasOne(CorrectionReviewEvent::class, 'proposal_id');
    }
}
