<?php

declare(strict_types=1);

namespace Afree\Inventory\Listeners;

use Afree\Catalog\Contracts\Events\ProductCreated;
use Afree\Catalog\Contracts\Services\ProductQuery;
use Afree\Inventory\Application\WarehouseService;
use Afree\Inventory\Infrastructure\Repositories\StockLevelStore;
use Illuminate\Support\Facades\DB;

final class HandleCatalogProductCreated
{
    public function __construct(
        private readonly ProductQuery $products,
        private readonly WarehouseService $warehouses,
        private readonly StockLevelStore $store,
    ) {}

    public function handle(ProductCreated $event): void
    {
        $product = $this->products->findActive($event->organizationId, $event->productId);
        if ($product === null || !$product->isStockable()) {
            return;
        }

        $defaultWarehouse = $this->warehouses->resolveDefault($event->organizationId);
        if ($defaultWarehouse === null) {
            return;
        }

        DB::transaction(function () use ($event, $defaultWarehouse): void {
            $this->store->lockOrCreate($event->organizationId, [[
                'product_id' => $event->productId,
                'warehouse_id' => $defaultWarehouse->id,
            ]]);
        }, 3);
    }
}
