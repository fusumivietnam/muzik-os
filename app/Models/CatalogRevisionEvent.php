<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\CatalogRevisionEventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $revision_id
 * @property int $sequence
 * @property string $action
 * @property int $actor_id
 * @property string $reason
 * @property CarbonImmutable $occurred_at
 */
#[Fillable(['revision_id', 'sequence', 'action', 'actor_id', 'reason', 'occurred_at'])]
class CatalogRevisionEvent extends Model
{
    /** @use HasFactory<CatalogRevisionEventFactory> */
    use HasFactory;

    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<CatalogRevision, $this> */
    public function revision(): BelongsTo
    {
        return $this->belongsTo(CatalogRevision::class, 'revision_id');
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
