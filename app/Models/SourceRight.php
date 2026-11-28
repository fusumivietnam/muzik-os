<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\SourceRightFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $source_id
 * @property int|null $recorded_by
 * @property int|null $supersedes_id
 * @property string|null $reason
 * @property string $use_scope
 * @property string $decision
 * @property string $decision_reference
 * @property CarbonImmutable $decided_at
 * @property CarbonImmutable|null $valid_until
 */
#[Fillable(['source_id', 'use_scope', 'decision', 'decision_reference', 'decided_at', 'valid_until', 'recorded_by', 'supersedes_id', 'reason'])]
class SourceRight extends Model
{
    /** @use HasFactory<SourceRightFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'decided_at' => 'datetime',
            'valid_until' => 'datetime',
        ];
    }

    /** @return BelongsTo<Source, $this> */
    public function source(): BelongsTo
    {
        return $this->belongsTo(Source::class);
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /** @return BelongsTo<SourceRight, $this> */
    public function predecessor(): BelongsTo
    {
        return $this->belongsTo(SourceRight::class, 'supersedes_id');
    }
}
