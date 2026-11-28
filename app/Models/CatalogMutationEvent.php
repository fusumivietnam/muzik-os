<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $sequence
 * @property int $actor_id
 * @property string $action
 * @property string $reason
 */
#[Fillable(['artist_id', 'release_id', 'recording_id', 'sequence', 'actor_id', 'action', 'reason', 'before_snapshot', 'after_snapshot', 'occurred_at'])]
class CatalogMutationEvent extends Model
{
    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'before_snapshot' => 'array',
            'after_snapshot' => 'array',
            'occurred_at' => 'datetime',
        ];
    }
}
