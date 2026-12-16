<?php

namespace App\Providers;

use App\Policies\CatalogPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureReviewUrl();

        RateLimiter::for('correction-form', fn (Request $request) => Limit::perMinute(30)->by('correction-form:'.hash('sha256', $request->ip() ?? 'unknown')));
        RateLimiter::for('correction-submit', function (Request $request): array {
            $client = hash('sha256', $request->ip() ?? 'unknown');

            return [
                Limit::perMinute(5)->by('correction-minute:'.$client),
                Limit::perHour(20)->by('correction-hour:'.$client),
                Limit::perMinute(60)->by('correction-global'),
            ];
        });

        Gate::define('catalog.view', [CatalogPolicy::class, 'viewInternal']);
        Gate::define('catalog.edit', [CatalogPolicy::class, 'edit']);
        Gate::define('catalog.review', [CatalogPolicy::class, 'review']);
        Gate::define('catalog.publish', [CatalogPolicy::class, 'publish']);
        Gate::define('catalog.rights', [CatalogPolicy::class, 'recordRights']);
    }

    /**
     * Use the verified, local synthetic review origin behind Codespaces forwarding.
     */
    private function configureReviewUrl(): void
    {
        $name = getenv('CODESPACE_NAME');

        if (! app()->environment('local') || getenv('CODESPACES') !== 'true'
            || getenv('MUZIK_ADM08_CONTAINER') !== '1'
            || getenv('GITHUB_CODESPACES_PORT_FORWARDING_DOMAIN') !== 'app.github.dev'
            || ! is_string($name) || ! preg_match('/^[a-zA-Z0-9-]+$/D', $name)) {
            return;
        }

        $origin = 'https://'.$name.'-8000.app.github.dev';

        if (config('app.url') !== $origin || config('session.secure') !== true || config('app.debug')) {
            return;
        }

        URL::useOrigin($origin);
        URL::forceScheme('https');
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
