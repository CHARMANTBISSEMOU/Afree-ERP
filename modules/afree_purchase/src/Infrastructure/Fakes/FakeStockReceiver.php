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
    private array $processedByKey = [];

    /**
     * @var array<string, bool>
     */
    private array $rejectedKeys = [];

    public function rejectNextKey(string $organizationId, string $idempotencyKey): void
    {
        $this->rejectedKeys[$organizationId . '::' . $idempotencyKey] = true;
    }

    public function receive(string $organizationId, StockReceiptItemInput $input): StockReceiptResult
    {
        $compositeKey = $organizationId . '::' . $input->idempotencyKey;

        if (isset($this->processedByKey[$compositeKey])) {
            return $this->processedByKey[$compositeKey];
        }

        if (isset($this->rejectedKeys[$compositeKey])) {
            return new StockReceiptResult(
                accepted: false,
                movementReference: '',
                message: 'Stock receipt rejected by fake inventory receiver.',
            );
        }

        $result = new StockReceiptResult(
            accepted: true,
            movementReference: 'STK-FAKE-' . substr(hash('sha256', $compositeKey), 0, 12),
            message: 'Accepted into warehouse ' . $input->warehouseId . '.',
        );

        $this->processedByKey[$compositeKey] = $result;

        return $result;
    }
}
