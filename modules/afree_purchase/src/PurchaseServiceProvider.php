<?php

declare(strict_types=1);

namespace Afree\Purchase;

use Afree\Purchase\Contracts\Services\ProductQuery;
use Afree\Purchase\Contracts\Services\StockReceiver;
use Afree\Purchase\Contracts\Services\SupplierQuery;
use Afree\Purchase\Infrastructure\Fakes\FakeProductQuery;
use Afree\Purchase\Infrastructure\Fakes\FakeStockReceiver;
use Afree\Purchase\Infrastructure\Fakes\FakeSupplierQuery;
use Illuminate\Support\ServiceProvider;

final class PurchaseServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        ->mergeConfigFrom(__DIR__ . '/../config/purchase.php', 'afree_purchase');

        ->app->singleton(SupplierQuery::class, FakeSupplierQuery::class);
        ->app->singleton(ProductQuery::class, FakeProductQuery::class);
        ->app->singleton(StockReceiver::class, FakeStockReceiver::class);
    }

    public function boot(): void
    {
        ->loadMigrationsFrom(__DIR__ . '/../migrations');

        if (->app->runningInConsole()) {
            ->publishes([
                __DIR__ . '/../config/purchase.php' => config_path('afree_purchase.php'),
            ], 'afree-purchase-config');
        }
    }
}