<?php

namespace App\Models;

use Database\Factories\ReleaseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $title
 * @property string|null $release_type
 * @property int|null $release_year
 * @property int|null $release_month
 * @property int|null $release_day
 */
#[Fillable(['title', 'release_type', 'release_year', 'release_month', 'release_day'])]
class Release extends Model
{
    /** @use HasFactory<ReleaseFactory> */
    use HasFactory;

    /** @return HasMany<Track, $this> */
    public function tracks(): HasMany
    {
        return $this->hasMany(Track::class)->orderBy('medium_no')->orderBy('position');
    }

    /** @return BelongsToMany<Artist, $this> */
    public function artists(): BelongsToMany
    {
        return $this->belongsToMany(Artist::class)->withPivot('position')->withTimestamps()->orderByPivot('position');
    }

    /** @return HasMany<Credit, $this> */
    public function credits(): HasMany
    {
        return $this->hasMany(Credit::class);
    }

    /** @return HasMany<MetadataClaim, $this> */
    public function metadataClaims(): HasMany
    {
        return $this->hasMany(MetadataClaim::class);
    }

    /** @return HasMany<CatalogRevision, $this> */
    public function revisions(): HasMany
    {
        return $this->hasMany(CatalogRevision::class);
    }
}
