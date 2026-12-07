<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\ClaimVerificationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property int $id
 * @property int|null $relationship_claim_id
 * @property int|null $credit_id
 * @property int|null $metadata_claim_id
 * @property int $reviewer_id
 * @property string $decision
 * @property string $reason
 * @property array<string, mixed> $claim_snapshot
 * @property list<array<string, mixed>> $evidence_snapshot
 * @property string $evidence_digest
 * @property CarbonImmutable $decided_at
 */
#[Fillable(['relationship_claim_id', 'credit_id', 'metadata_claim_id', 'reviewer_id', 'decision', 'reason', 'claim_snapshot', 'evidence_snapshot', 'evidence_digest', 'decided_at'])]
class ClaimVerification extends Model
{
    /** @use HasFactory<ClaimVerificationFactory> */
    use HasFactory;

    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'claim_snapshot' => 'array',
            'evidence_snapshot' => 'array',
            'decided_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Credit, $this> */
    public function credit(): BelongsTo
    {
        return $this->belongsTo(Credit::class);
    }

    /** @return BelongsTo<MetadataClaim, $this> */
    public function metadataClaim(): BelongsTo
    {
        return $this->belongsTo(MetadataClaim::class);
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    /** @return BelongsToMany<CatalogRevision, $this> */
    public function revisions(): BelongsToMany
    {
        return $this->belongsToMany(CatalogRevision::class, 'catalog_revision_verifications', 'verification_id', 'revision_id');
    }

    /** @return BelongsTo<RelationshipClaim, $this> */
    public function relationshipClaim(): BelongsTo
    {
        return $this->belongsTo(RelationshipClaim::class);
    }
}
