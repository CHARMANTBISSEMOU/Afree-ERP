<?php

declare(strict_types=1);

namespace Afree\Purchase\Infrastructure;

use Afree\Inventory\Contracts\Services\StockReceiptCommand;
use Afree\Inventory\Contracts\StockReceiptRejected;
use Afree\Purchase\Application\Ports\StockReceiptRequest;
use Afree\Purchase\Application\Ports\StockReceiptResult;
use Afree\Purchase\Application\Ports\StockReceiver;
use Afree\Purchase\Application\Ports\StockReceptionRejectedException;

final readonly class InventoryStockReceiver implements StockReceiver
{
    public function __construct(private StockReceiptCommand $stock) {}

    public function receive(string $organizationId, StockReceiptRequest $request): StockReceiptResult
    {
        $references = [];
        try {
            foreach ($request->lines as $line) {
                $key = 'purchase:'.hash('sha256', $request->idempotencyKey."\0".$line->purchaseOrderLineId);
                $references[$line->receiptLineReference] = $this->stock->receive(
                    $organizationId,
                    $line->productId,
                    $request->warehouseId,
                    $line->quantity,
                    $line->receiptLineReference,
                    $key,
                    $request->actorId,
                );
            }
        } catch (StockReceiptRejected $error) {
            throw new StockReceptionRejectedException($error->reason, $error->getMessage());
        }

        return new StockReceiptResult($references);
    }
}
