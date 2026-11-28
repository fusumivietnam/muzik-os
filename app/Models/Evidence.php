<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\EvidenceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int|null $relationship_claim_id
 * @property int $source_id
 * @property int|null $credit_id
 * @property int|null $metadata_claim_id
 * @property string $locator
 * @property string $stance
 * @property CarbonImmutable|null $observed_on
 * @property string|null $credited_as
 * @property string|null $role_as_written
 */
#[Fillable(['relationship_claim_id', 'source_id', 'credit_id', 'metadata_claim_id', 'locator', 'stance', 'observed_on', 'credited_as', 'role_as_written'])]
class Evidence extends Model
{
    /** @use HasFactory<EvidenceFactory> */
    use HasFactory;

    protected $table = 'evidence';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'observed_on' => 'date',
        ];
    }

    /** @return BelongsTo<Source, $this> */
    public function source(): BelongsTo
    {
        return $this->belongsTo(Source::class);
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

    /** @return BelongsTo<RelationshipClaim, $this> */
    public function relationshipClaim(): BelongsTo
    {
        return $this->belongsTo(RelationshipClaim::class);
    }
}
