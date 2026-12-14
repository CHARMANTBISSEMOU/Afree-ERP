<?php

declare(strict_types=1);

namespace Afree\Crm;

use Afree\Crm\Console\SyncCrmPermissions;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

final class CrmServiceProvider extends ServiceProvider
{
    public const MODULE_ID = 'afree_crm';

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/crm.php', 'crm');
    }

    public function boot(): void
    {
        $root = dirname(__DIR__);
        $this->loadMigrationsFrom($root.'/migrations');
        $this->loadViewsFrom($root.'/resources/views', 'crm');
        $this->loadTranslationsFrom($root.'/resources/lang', 'crm');

        if (! $this->app->routesAreCached()) {
            Route::middleware('web')->group($root.'/routes/web.php');
            Route::middleware('web')->group($root.'/routes/api.php');
        }

        if ($this->app->runningInConsole()) {
            $this->commands([SyncCrmPermissions::class]);
        }
    }
}
