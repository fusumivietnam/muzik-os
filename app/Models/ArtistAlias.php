<?php

namespace App\Models;

use Database\Factories\ArtistAliasFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $artist_id
 * @property string $name
 */
#[Fillable(['artist_id', 'name'])]
class ArtistAlias extends Model
{
    /** @use HasFactory<ArtistAliasFactory> */
    use HasFactory;

    /** @return BelongsTo<Artist, $this> */
    public function artist(): BelongsTo
    {
        return $this->belongsTo(Artist::class);
    }
}
