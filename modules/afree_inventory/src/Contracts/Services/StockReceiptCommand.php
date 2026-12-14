<?php

declare(strict_types=1);

namespace Afree\Inventory\Contracts\Services;

use Afree\Inventory\Contracts\StockReceiptRejected;

interface StockReceiptCommand
{
    /**
     * Entrée physique pour un appelant métier autorisé. La référence renvoyée
     * est stable quand le même appel est rejoué avec la même clé.
     *
     * @throws StockReceiptRejected
     */
    public function receive(
        string $organizationId,
        string $productId,
        string $warehouseId,
        string $quantity,
        string $sourceReference,
        string $idempotencyKey,
        ?int $actorId,
    ): string;
}
