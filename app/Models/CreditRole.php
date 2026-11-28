<?php

namespace App\Models;

use Database\Factories\CreditRoleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $code
 * @property string $label
 */
#[Fillable(['code', 'label'])]
class CreditRole extends Model
{
    /** @use HasFactory<CreditRoleFactory> */
    use HasFactory;

    /** @return HasMany<Credit, $this> */
    public function credits(): HasMany
    {
        return $this->hasMany(Credit::class);
    }
}
