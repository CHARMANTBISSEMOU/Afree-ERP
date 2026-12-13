<?php

declare(strict_types=1);

namespace Afree\Sales;

use Afree\Catalog\Contracts\Services\ProductQuery;
use Afree\Inventory\Contracts\Services\StockQuery;
use Afree\Inventory\Contracts\Services\StockReservationGateway;
use Afree\Sales\Contracts\Exceptions\StockBridgeException;
use Afree\Sales\Contracts\Services\StockBridge;
use Afree\Sales\Stock\ModuleStockAdapter;
use Afree\Sales\Stock\SimulatedStockBridge;
use Illuminate\Support\ServiceProvider;

final class SalesServiceProvider extends ServiceProvider
{
    public const MODULE_ID = 'afree_sales';

    public function register(): void
    {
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

            if ($app->environment('local', 'testing')) {
                return new SimulatedStockBridge();
            }

            throw new StockBridgeException('Les modules afree_inventory et afree_catalog sont requis pour exécuter les ventes.');
        });
    }

    public function boot(): void
    {
        $root = dirname(__DIR__);

        if (is_dir($root.'/migrations')) {
            $this->loadMigrationsFrom($root.'/migrations');
        }
        if (is_dir($root.'/resources/views')) {
            $this->loadViewsFrom($root.'/resources/views', 'afree_sales');
        }
    }
}
