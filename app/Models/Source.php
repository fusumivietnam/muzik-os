<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\SourceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $title
 * @property string|null $kind
 * @property string|null $publisher
 * @property string|null $reference_uri
 * @property CarbonImmutable|null $reference_date
 */
#[Fillable(['title', 'kind', 'publisher', 'reference_uri', 'reference_date'])]
class Source extends Model
{
    /** @use HasFactory<SourceFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'reference_date' => 'date',
        ];
    }

    /** @return HasMany<Evidence, $this> */
    public function evidence(): HasMany
    {
        return $this->hasMany(Evidence::class);
    }

    /** @return HasMany<SourceRight, $this> */
    public function rights(): HasMany
    {
        return $this->hasMany(SourceRight::class);
    }

    public function hasUnambiguousRecordedAllowance(string $scope, CarbonInterface $at): bool
    {
        $decisions = $this->rights()
            ->where('use_scope', $scope)
            ->where('decided_at', '<=', $at)
            ->get();

        // Conservative evidence summary only; never authorizes actual ingestion.
        $decision = $decisions->first();

        return $decisions->count() === 1
            && $decision !== null
            && $decision->decision === 'allowed'
            && ($decision->valid_until === null || $decision->valid_until->gt($at));
    }
}
