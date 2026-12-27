<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CorrectionIntake
{
    public static function enabled(): bool
    {
        return app()->environment('testing') && (config('catalog.synthetic_corrections') === true
            || (getenv('GITHUB_ACTIONS') === 'true' && getenv('MUZIK_VISUAL_CI') === '1'
                && config('database.default') === 'pgsql'
                && config('database.connections.pgsql.host') === '127.0.0.1'
                && config('database.connections.pgsql.database') === 'muzik_test'
                && config('database.connections.pgsql.username') === 'muzik_ci'
                && config('database.connections.pgsql.url') === null));
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (! self::enabled()) {
            return response()->json(['message' => 'Not found.'], 404, ['Cache-Control' => 'no-store']);
        }

        return $next($request);
    }
}
