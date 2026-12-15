<?php

declare(strict_types=1);

namespace Afree\Sales;

use Afree\Base\Security\RequireActiveOrganization;
use Afree\Sales\Console\SyncSalesPermissions;
use Afree\Sales\Security\EnsureSalesActive;
use Afree\Catalog\Contracts\Services\ProductQuery;
use Afree\Inventory\Contracts\Services\StockQuery;
use Afree\Inventory\Contracts\Services\StockReservationGateway;
use Afree\Sales\Contracts\Exceptions\StockBridgeException;
use Afree\Sales\Contracts\Services\StockBridge;
use Afree\Sales\Stock\ModuleStockAdapter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

final class SalesServiceProvider extends ServiceProvider
{
    public const MODULE_ID = 'afree_sales';

    public function register(): void
    {
        $this->app->singleton(\Afree\Sales\Contracts\Services\OrderQuery::class, \Afree\Sales\Infrastructure\Repositories\DatabaseOrderQuery::class);
        $this->mergeConfigFrom(__DIR__.'/../config/sales.php', 'sales');
        $this->app->bind(\Afree\Sales\Application\Ports\QuoteRepository::class, \Afree\Sales\Infrastructure\Repositories\DatabaseQuoteRepository::class);
$this->app->bind(\Afree\Sales\Application\Ports\QuoteEvents::class, \Afree\Sales\Infrastructure\Events\LaravelQuoteEvents::class);
$this->app->singleton(\Afree\Sales\Contracts\Services\QuoteQuery::class, \Afree\Sales\Infrastructure\Repositories\DatabaseQuoteQuery::class);

        $this->app->singleton(StockBridge::class, function ($app): StockBridge {
            if (interface_exists(StockReservationGateway::class)
                && interface_exists(StockQuery::class)
                && interface_exists(ProductQuery::class)
                && $app->bound(StockReservationGateway::class)
                && $app->bound(StockQuery::class)
                && $app->bound(ProductQuery::class)) {
                return new ModuleStockAdapter(
                    $app->make(StockReservationGateway::class),
                    $app->make(StockQuery::class),
                    $app->make(ProductQuery::class),
                );
            }


            throw new StockBridgeException('Les modules afree_inventory et afree_catalog sont requis pour exécuter les ventes.');
        });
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
