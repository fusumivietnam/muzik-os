<?php

namespace App\Models;

use Database\Factories\MetadataClaimFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int|null $artist_id
 * @property int|null $release_id
 * @property int|null $recording_id
 * @property string $field
 * @property mixed $asserted_value
 */
#[Fillable(['artist_id', 'release_id', 'recording_id', 'field', 'asserted_value'])]
class MetadataClaim extends Model
{
    /** @use HasFactory<MetadataClaimFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'asserted_value' => 'json',
        ];
    }

    /** @return BelongsTo<Artist, $this> */
    public function artist(): BelongsTo
    {
        return $this->belongsTo(Artist::class);
    }

    /** @return BelongsTo<Release, $this> */
    public function release(): BelongsTo
    {
        return $this->belongsTo(Release::class);
    }

    /** @return BelongsTo<Recording, $this> */
    public function recording(): BelongsTo
    {
        return $this->belongsTo(Recording::class);
    }

    /** @return HasMany<Evidence, $this> */
    public function evidence(): HasMany
    {
        return $this->hasMany(Evidence::class);
    }

    public function evidenceSummary(): string
    {
        if ($this->evidence()->where('stance', 'disputes')->exists()) {
            return 'disputed';
        }

        return $this->evidence()->where('stance', 'supports')->exists() ? 'supported' : 'unverified';
    }

    /** @return HasMany<ClaimVerification, $this> */
    public function verifications(): HasMany
    {
        return $this->hasMany(ClaimVerification::class);
    }
}
