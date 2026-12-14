<?php

declare(strict_types=1);

namespace Afree\Purchase\Application\Ports;

/**
 * Ligne transmise au port StockReceiver lors d'une réception fournisseur.
 */
final readonly class StockReceiptLineRequest
{
    public function __construct(
        public string $purchaseOrderLineId,
        public string $productId,
        public string $unitCode,
        public string $quantity,
        public string $receiptLineReference,
    ) {}
}
