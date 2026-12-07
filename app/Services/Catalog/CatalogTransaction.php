<?php

namespace App\Services\Catalog;

use Closure;
use Illuminate\Support\Facades\DB;

class CatalogTransaction
{
    /**
     * @template T
     *
     * @param  Closure(): T  $operation
     * @return T
     */
    public static function run(Closure $operation): mixed
    {
        return DB::transaction(function () use ($operation) {
            DB::select('SELECT pg_advisory_xact_lock(721901, 1)');

            return $operation();
        });
    }
}
