<?php

declare(strict_types=1);

namespace Afree\Sales;

use Afree\Sales\Stock\Contracts\StockBridge;
use Afree\Sales\Stock\Exceptions\StockBridgeException;
use Afree\Sales\Stock\ModuleStockAdapter;
use Afree\Sales\Stock\SimulatedStockBridge;
use Illuminate\Support\ServiceProvider;

final class SalesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(StockBridge::class, function ($app): StockBridge {
            // Remplacer par le FQCN réel exposé par le groupe 4 (modules/afree_stock/src/Contracts/...)
            $realContract = 'Afree\\Stock\\Contracts\\StockContract';

            if (interface_exists($realContract) && $app->bound($realContract)) {
                return new ModuleStockAdapter($app->make($realContract));
            }

            if ($app->environment('local', 'testing')) {
                return new SimulatedStockBridge();
            }

            throw new StockBridgeException('Le module afree_stock est requis pour exécuter les ventes.');
        });
    }

    public function boot(): void
    {
        if (is_dir(__DIR__.'/../migrations')) {
            $this->loadMigrationsFrom(__DIR__.'/../migrations');
        }
        if (is_dir(__DIR__.'/../resources/views')) {
            $this->loadViewsFrom(__DIR__.'/../resources/views', 'afree_sales');
        }
    }
}
