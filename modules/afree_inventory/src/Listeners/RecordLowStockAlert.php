<?php

declare(strict_types=1);

namespace Afree\Inventory\Listeners;

use Afree\Inventory\Application\StockAlertService;
use Afree\Inventory\Contracts\Events\StockLevelLow;

/**
 * Écoute StockLevelLow (publié une seule fois, au passage sous le seuil, après le commit)
 * et crée la notification affichée dans l'application.
 */
final class RecordLowStockAlert
{
    public function __construct(private readonly StockAlertService $alerts) {}

    public function handle(StockLevelLow $event): void
    {
        $this->alerts->raise(
            $event->organizationId,
            $event->productId,
            $event->warehouseId,
            $event->availableQuantity,
            $event->alertThreshold,
        );
    }
}
