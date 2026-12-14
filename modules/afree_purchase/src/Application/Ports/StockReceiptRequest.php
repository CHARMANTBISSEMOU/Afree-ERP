<?php

declare(strict_types=1);

namespace Afree\Purchase\Application\Ports;

/**
 * Demande d'entrée en stock transmise à StockReceiver.
 */
final readonly class StockReceiptRequest
{
    /**
     * @param  list<StockReceiptLineRequest>  $lines
     */
    public function __construct(
        public string $purchaseOrderId,
        public string $purchaseOrderReference,
        public string $receiptReference,
        public string $warehouseId,
        public string $idempotencyKey,
        public array $lines,
        public ?int $actorId = null,
    ) {}
}
