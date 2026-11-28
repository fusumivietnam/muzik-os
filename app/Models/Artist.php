<?php

namespace App\Models;

use Database\Factories\ArtistFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $display_name
 * @property string|null $kind
 */
#[Fillable(['display_name', 'kind'])]
class Artist extends Model
{
    /** @use HasFactory<ArtistFactory> */
    use HasFactory;

    /** @return HasMany<ArtistAlias, $this> */
    public function aliases(): HasMany
    {
        return $this->hasMany(ArtistAlias::class);
    }

    /** @return BelongsToMany<Release, $this> */
    public function releases(): BelongsToMany
    {
        return $this->belongsToMany(Release::class)->withPivot('position')->withTimestamps();
    }

    /** @return BelongsToMany<Recording, $this> */
    public function recordings(): BelongsToMany
    {
        return $this->belongsToMany(Recording::class)->withPivot('position')->withTimestamps();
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
