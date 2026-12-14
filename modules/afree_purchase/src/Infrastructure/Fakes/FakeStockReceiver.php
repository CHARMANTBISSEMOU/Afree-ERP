<?php

declare(strict_types=1);

namespace Afree\Purchase\Infrastructure\Fakes;

use Afree\Purchase\Contracts\Dto\StockReceiptItemInput;
use Afree\Purchase\Contracts\Dto\StockReceiptResult;
use Afree\Purchase\Contracts\Services\StockReceiver;

final class FakeStockReceiver implements StockReceiver
{
    /**
     * @var array<string, StockReceiptResult>
     */
    private array  = [];

    /**
     * @var array<string, bool>
     */
    private array  = [];

    public function rejectNextKey(string , string ): void
    {
        ->rejectedKeys[ . '::' . ] = true;
    }

    public function receive(string , StockReceiptItemInput ): StockReceiptResult
    {
         =  . '::' . ->idempotencyKey;

        if (isset(->processedByKey[])) {
            return ->processedByKey[];
        }

        if (isset(->rejectedKeys[])) {
            return new StockReceiptResult(
                accepted: false,
                movementReference: '',
                message: 'Stock receipt rejected by fake inventory receiver.',
            );
        }

         = new StockReceiptResult(
            accepted: true,
            movementReference: 'STK-FAKE-' . substr(hash('sha256', ), 0, 12),
            message: 'Accepted into warehouse ' . ->warehouseId . '.',
        );

        ->processedByKey[] = ;

        return ;
    }
}