<?php

declare(strict_types=1);

namespace Afree\Billing;

use Afree\Billing\Contracts\Services\InvoiceQuery;
use Afree\Billing\Infrastructure\Repositories\EloquentInvoiceQuery;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Route;

final class BillingServiceProvider extends ServiceProvider
{
    public const MODULE_ID = 'afree_billing';

    public function register(): void
    {
        $this->mergeConfigFrom(dirname(__DIR__).'/config/billing.php', 'billing');
        $this->app->bind(InvoiceQuery::class, EloquentInvoiceQuery::class);
    }

    public function boot(): void
    {
        $root = dirname(__DIR__);
        $this->loadMigrationsFrom($root.'/migrations');
        $this->loadViewsFrom($root.'/resources/views', 'billing');

        if (! $this->app->routesAreCached()) {
            $this->loadRoutesFrom($root.'/routes/web.php');
            Route::middleware('api')->prefix('api/v1')->group($root.'/routes/api.php');
        }
    }
}
