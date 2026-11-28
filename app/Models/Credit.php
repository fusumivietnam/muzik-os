<?php

namespace App\Models;

use Database\Factories\CreditFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $artist_id
 * @property int $credit_role_id
 * @property int|null $recording_id
 * @property int|null $release_id
 */
#[Fillable(['artist_id', 'credit_role_id', 'recording_id', 'release_id'])]
class Credit extends Model
{
    /** @use HasFactory<CreditFactory> */
    use HasFactory;

    /** @return BelongsTo<Artist, $this> */
    public function artist(): BelongsTo
    {
        return $this->belongsTo(Artist::class);
    }

    /** @return BelongsTo<CreditRole, $this> */
    public function creditRole(): BelongsTo
    {
        return $this->belongsTo(CreditRole::class);
    }

    /** @return BelongsTo<Recording, $this> */
    public function recording(): BelongsTo
    {
        return $this->belongsTo(Recording::class);
    }

    /** @return BelongsTo<Release, $this> */
    public function release(): BelongsTo
    {
        return $this->belongsTo(Release::class);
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
