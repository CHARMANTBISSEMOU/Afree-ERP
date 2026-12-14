<?php

declare(strict_types=1);

namespace Afree\Reporting\Listeners;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Catalog\Contracts\Services\ProductQuery;
use Afree\Inventory\Contracts\Events\StockLevelLow;
use Afree\Reporting\Application\Alert\EvaluateLowStock;
use Afree\Reporting\ReportingServiceProvider;

final class RecordStockLevelLow
{
    public function __construct(
        private readonly ModuleLifecycle $modules,
        private readonly ProductQuery $products,
        private readonly EvaluateLowStock $alerts,
    ) {}

    public function handle(StockLevelLow $event): void
    {
        $active = $this->modules->activeModuleIds($event->organizationId);
        if (! in_array(ReportingServiceProvider::CATALOG_ID, $active, true)
            || ! in_array('afree_inventory', $active, true)) {
            return;
        }

        $productName = $this->products->findHistorical($event->organizationId, $event->productId)?->name
            ?? $event->productId;
        $this->alerts->handle(
            $event->organizationId,
            $event->productId,
            $productName,
            $event->availableQuantity,
            warehouseId: $event->warehouseId,
            inventoryThreshold: $event->alertThreshold,
        );
    }
}
