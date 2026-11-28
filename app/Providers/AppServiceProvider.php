<?php

namespace App\Providers;

use App\Policies\CatalogPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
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

        Gate::define('catalog.view', [CatalogPolicy::class, 'viewInternal']);
        Gate::define('catalog.edit', [CatalogPolicy::class, 'edit']);
        Gate::define('catalog.review', [CatalogPolicy::class, 'review']);
        Gate::define('catalog.publish', [CatalogPolicy::class, 'publish']);
        Gate::define('catalog.rights', [CatalogPolicy::class, 'recordRights']);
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
