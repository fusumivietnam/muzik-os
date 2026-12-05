<?php

namespace App\Models;

use Database\Factories\RelationshipClaimFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $kind
 * @property int|null $artist_alias_id
 * @property int|null $billed_artist_id
 * @property int|null $release_id
 * @property int|null $recording_id
 * @property int|null $track_id
 * @property string|null $asserted_alias
 * @property int|null $asserted_position
 * @property int|null $asserted_medium_no
 * @property int|null $asserted_recording_id
 * @property string|null $asserted_display_title
 */
#[Fillable(['kind', 'artist_alias_id', 'billed_artist_id', 'release_id', 'recording_id', 'track_id', 'asserted_alias', 'asserted_position', 'asserted_medium_no', 'asserted_recording_id', 'asserted_display_title'])]
class RelationshipClaim extends Model
{
    /** @use HasFactory<RelationshipClaimFactory> */
    use HasFactory;

    /** @return BelongsTo<ArtistAlias, $this> */
    public function artistAlias(): BelongsTo
    {
        return $this->belongsTo(ArtistAlias::class);
    }

    /** @return HasMany<Evidence, $this> */
    public function evidence(): HasMany
    {
        return $this->hasMany(Evidence::class);
    }

    /** @return HasMany<ClaimVerification, $this> */
    public function verifications(): HasMany
    {
        return $this->hasMany(ClaimVerification::class);
    }

    public function evidenceSummary(): string
    {
        if ($this->evidence()->where('stance', 'disputes')->exists()) {
            return 'disputed';
        }

        return $this->evidence()->where('stance', 'supports')->exists() ? 'supported' : 'unverified';
    }
}
