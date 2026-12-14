<?php

declare(strict_types=1);

namespace Afree\Inventory\Application;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Inventory\Contracts\Services\StockReceiptCommand;
use Afree\Inventory\Contracts\StockReceiptRejected;
use Afree\Inventory\Domain\InventoryException;
use Afree\Inventory\InventoryServiceProvider;

final readonly class InventoryStockReceiptCommand implements StockReceiptCommand
{
    public function __construct(
        private ModuleLifecycle $modules,
        private MovementService $movements,
    ) {}

    public function receive(
        string $organizationId,
        string $productId,
        string $warehouseId,
        string $quantity,
        string $sourceReference,
        string $idempotencyKey,
        ?int $actorId,
    ): string {
        $active = $this->modules->activeModuleIds($organizationId);
        if (! in_array(InventoryServiceProvider::MODULE_ID, $active, true) || ! in_array('afree_catalog', $active, true)) {
            throw new StockReceiptRejected('inventory.inactive', 'Activez les extensions Stocks et Catalogue avant de réceptionner cette commande.');
        }

        try {
            return (string) $this->movements->receive(
                $organizationId,
                $productId,
                $warehouseId,
                $quantity,
                'Réception fournisseur',
                $sourceReference,
                $idempotencyKey,
                $actorId,
            )->getKey();
        } catch (InventoryException $error) {
            throw new StockReceiptRejected($error->errorCode, $error->getMessage());
        }
    }
}
