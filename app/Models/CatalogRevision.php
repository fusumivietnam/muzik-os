<?php

namespace App\Models;

use Database\Factories\CatalogRevisionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int|null $artist_id
 * @property int|null $release_id
 * @property int|null $recording_id
 * @property int $revision_no
 * @property int $created_by
 * @property array<string, mixed> $payload
 * @property string $content_sha256
 */
#[Fillable(['artist_id', 'release_id', 'recording_id', 'revision_no', 'created_by', 'payload', 'content_sha256', 'created_at'])]
class CatalogRevision extends Model
{
    /** @use HasFactory<CatalogRevisionFactory> */
    use HasFactory;

    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'created_at' => 'datetime',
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

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<CatalogRevisionEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(CatalogRevisionEvent::class, 'revision_id')->orderBy('sequence');
    }

    /** @return BelongsToMany<ClaimVerification, $this> */
    public function verifications(): BelongsToMany
    {
        return $this->belongsToMany(ClaimVerification::class, 'catalog_revision_verifications', 'revision_id', 'verification_id');
    }
}
