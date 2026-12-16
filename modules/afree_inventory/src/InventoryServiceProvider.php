<?php

declare(strict_types=1);

namespace Afree\Inventory;

use Afree\Base\Modules\Contracts\WorkspacePrioritySource;
use Afree\Catalog\Contracts\Events\ProductArchived;
use Afree\Catalog\Contracts\Events\ProductCreated;
use Afree\Inventory\Application\CatalogLinks;
use Afree\Inventory\Application\EloquentStockQuery;
use Afree\Inventory\Application\InventoryReservationService;
use Afree\Inventory\Application\InventoryStockReceiptCommand;
use Afree\Inventory\Application\NullExpectedStockProvider;
use Afree\Inventory\Application\StockAlertService;
use Afree\Inventory\Application\StockAlertWorkspacePriority;
use Afree\Inventory\Console\SyncInventoryPermissions;
use Afree\Inventory\Contracts\Events\StockLevelLow;
use Afree\Inventory\Contracts\Services\ExpectedStockProvider;
use Afree\Inventory\Contracts\Services\PartialStockReservationGateway;
use Afree\Inventory\Contracts\Services\StockQuery;
use Afree\Inventory\Contracts\Services\StockReceiptCommand;
use Afree\Inventory\Contracts\Services\StockReservationGateway;
use Afree\Inventory\Listeners\HandleCatalogProductArchived;
use Afree\Inventory\Listeners\HandleCatalogProductCreated;
use Afree\Inventory\Listeners\RecordLowStockAlert;
use Afree\Inventory\Security\InventoryGate;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

final class InventoryServiceProvider extends ServiceProvider
{
    public const MODULE_ID = 'afree_inventory';

    public function register(): void
    {
        $this->app->tag(StockAlertWorkspacePriority::class, WorkspacePrioritySource::class);
        $this->mergeConfigFrom(__DIR__.'/../config/inventory.php', 'inventory');

        $this->app->bind(ExpectedStockProvider::class, NullExpectedStockProvider::class);
        $this->app->bind(StockQuery::class, EloquentStockQuery::class);
        $this->app->bind(StockReservationGateway::class, InventoryReservationService::class);
        $this->app->bind(PartialStockReservationGateway::class, InventoryReservationService::class);
        $this->app->bind(StockReceiptCommand::class, InventoryStockReceiptCommand::class);
    }

    public function boot(): void
    {
        $root = dirname(__DIR__);

        $this->loadMigrationsFrom($root.'/migrations');
        $this->loadViewsFrom($root.'/resources/views', 'inventory');
        $this->loadTranslationsFrom($root.'/resources/lang', 'inventory');

        Event::listen(ProductCreated::class, HandleCatalogProductCreated::class);
        Event::listen(ProductArchived::class, HandleCatalogProductArchived::class);
        Event::listen(StockLevelLow::class, RecordLowStockAlert::class);

        // Pastille « Alertes (N) » sur tous les écrans Stocks.
        View::composer('inventory::frame', function ($view): void {
            $org = request()->attributes->get('organization_id');
            $view->with('openAlertCount', is_string($org) ? $this->app->make(StockAlertService::class)->openCount($org) : 0);
        });

        // Onglets et boutons de saisie : masqués pour un compte en lecture seule.
        View::composer(['inventory::frame', 'inventory::movements.index', 'inventory::movements.receipt', 'inventory::movements.issue', 'inventory::movements.transfer', 'inventory::stock.index', 'inventory::dashboard.index'], function ($view): void {
            $org = request()->attributes->get('organization_id');
            $user = request()->user();
            $can = fn (string $permission): bool => is_string($org) && $user !== null
                && $this->app->make(InventoryGate::class)->allows((int) $user->id, $org, $permission);
            $view->with('canMoveStock', $can('inventory.movement.create'));
            $view->with('canManageReservations', $can('inventory.reservation.manage'));
            // Bouton « Créer l'article dans le Catalogue » : seulement avec la permission catalog.product.create.
            $view->with('catalogCreateUrl', $this->app->make(CatalogLinks::class)
                ->createUrl($user === null ? null : (int) $user->id, is_string($org) ? $org : null));
        });

        if (!$this->app->routesAreCached()) {
            Route::middleware('web')->group($root.'/routes/web.php');
            Route::middleware('web')->prefix('api/v1/inventory')->group($root.'/routes/api.php');
        }

        if ($this->app->runningInConsole()) {
            $this->commands([SyncInventoryPermissions::class]);
        }
    }
}
