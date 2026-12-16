<?php

declare(strict_types=1);

namespace Afree\Purchase;

use Afree\Base\Modules\Contracts\WorkspacePrioritySource;
use Afree\Inventory\Contracts\Events\StockLevelLow;
use Afree\Inventory\Contracts\Services\StockReceiptCommand;
use Afree\Purchase\Application\EloquentPurchaseOrderQuery;
use Afree\Purchase\Application\EloquentPurchaseOrderStatusUpdater;
use Afree\Purchase\Application\Ports\StockReceiver;
use Afree\Purchase\Application\Ports\UnavailableStockReceiver;
use Afree\Purchase\Application\ReceiptWorkspacePriority;
use Afree\Purchase\Application\ReorderSuggestions;
use Afree\Purchase\Console\SyncPurchasePermissions;
use Afree\Purchase\Contracts\Services\PurchaseOrderQuery;
use Afree\Purchase\Contracts\Services\PurchaseOrderStatusUpdater;
use Afree\Purchase\Infrastructure\InventoryStockReceiver;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Provider Laravel du module Achats (M06).
 */
final class PurchaseServiceProvider extends ServiceProvider
{
    public const MODULE_ID = 'afree_purchase';

    public function register(): void
    {
        $this->app->tag(ReceiptWorkspacePriority::class, WorkspacePrioritySource::class);
        $this->mergeConfigFrom(__DIR__.'/../config/purchase.php', 'purchase');

        $this->app->bind(PurchaseOrderQuery::class, EloquentPurchaseOrderQuery::class);
        $this->app->bind(\Afree\Purchase\Contracts\Services\SupplierOrderHistory::class, EloquentPurchaseOrderQuery::class);
        $this->app->bind(PurchaseOrderStatusUpdater::class, EloquentPurchaseOrderStatusUpdater::class);
        $this->app->bind(StockReceiver::class, static fn ($app): StockReceiver => $app->bound(StockReceiptCommand::class)
            ? $app->make(InventoryStockReceiver::class)
            : $app->make(UnavailableStockReceiver::class));
    }

    public function boot(): void
    {
        $root = dirname(__DIR__);
        $this->loadMigrationsFrom($root.'/migrations');
        $this->loadViewsFrom($root.'/resources/views', 'purchase');
        $this->loadTranslationsFrom($root.'/resources/lang', 'purchase');
        Event::listen(StockLevelLow::class, [ReorderSuggestions::class, 'record']);

        if (! $this->app->routesAreCached()) {
            Route::middleware('web')->group($root.'/routes/web.php');
            Route::middleware('web')->prefix('api/v1/purchase')->group($root.'/routes/api.php');
        }

        if ($this->app->runningInConsole()) {
            $this->commands([SyncPurchasePermissions::class]);
        }
    }
}
