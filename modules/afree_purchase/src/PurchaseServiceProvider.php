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
        $this->mergeConfigFrom(__DIR__ . '/../config/purchase.php', 'afree_purchase');

        $this->app->singleton(SupplierQuery::class, FakeSupplierQuery::class);
        $this->app->singleton(ProductQuery::class, FakeProductQuery::class);
        $this->app->singleton(StockReceiver::class, FakeStockReceiver::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../migrations');

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../config/purchase.php' => config_path('afree_purchase.php'),
            ], 'afree-purchase-config');
        }
    }
}
