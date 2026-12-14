<?php

declare(strict_types=1);

namespace Afree\Sales;

use Afree\Base\Security\RequireActiveOrganization;
use Afree\Sales\Console\SyncSalesPermissions;
use Afree\Sales\Security\EnsureSalesActive;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

final class SalesServiceProvider extends ServiceProvider
{
    public const MODULE_ID = 'afree_sales';

    public function register(): void
    {
        $this->app->singleton(\Afree\Sales\Contracts\Services\OrderQuery::class, \Afree\Sales\Infrastructure\Repositories\DatabaseOrderQuery::class);
        $this->mergeConfigFrom(__DIR__.'/../config/sales.php', 'sales');
    }

    public function boot(): void
    {
        $root = dirname(__DIR__);
        $this->loadMigrationsFrom($root.'/migrations');
        $this->loadViewsFrom($root.'/resources/views', 'sales');
        $this->loadTranslationsFrom($root.'/resources/lang', 'sales');

        if (! $this->app->routesAreCached()) {
            $guard = ['web', 'auth', RequireActiveOrganization::class, EnsureSalesActive::class];
            Route::middleware($guard)->prefix('espace/afree_sales')->name('sales.')->group($root.'/routes/web.php');
            // Session du socle (pas de jeton d'API disponible) : à confirmer avec le groupe 1.
            Route::middleware($guard)->prefix('api/v1/sales')->name('sales.api.')->group($root.'/routes/api.php');
        }

        if ($this->app->runningInConsole()) {
            $this->commands([SyncSalesPermissions::class]);
        }
    }
}
