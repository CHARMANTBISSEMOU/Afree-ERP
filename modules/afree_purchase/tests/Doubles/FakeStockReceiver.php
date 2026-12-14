<?php

declare(strict_types=1);

namespace Afree\Purchase\Tests\Doubles;

use Afree\Purchase\Application\Ports\StockReceiptRequest;
use Afree\Purchase\Application\Ports\StockReceiptResult;
use Afree\Purchase\Application\Ports\StockReceiver;
use Afree\Purchase\Application\Ports\StockReceptionRejectedException;

/**
 * Doublure de test du port StockReceiver (acceptation ou refus simulé + journal d'appels).
 */
final class FakeStockReceiver implements StockReceiver
{
    /** @var list<array{organization_id: string, request: StockReceiptRequest}> */
    public array $calls = [];

    private ?string $rejectCode = null;

    private ?string $rejectMessage = null;

    public function rejectNext(string $code = 'inventory.reception_refused', string $message = 'Réception refusée par StockReceiver.'): void
    {
        $this->rejectCode = $code;
        $this->rejectMessage = $message;
    }

    public function acceptAll(): void
    {
        $this->rejectCode = null;
        $this->rejectMessage = null;
    }

    public function receive(string $organizationId, StockReceiptRequest $request): StockReceiptResult
    {
        $this->calls[] = [
            'organization_id' => $organizationId,
            'request' => $request,
        ];

        if ($this->rejectCode !== null) {
            throw new StockReceptionRejectedException(
                $this->rejectCode,
                $this->rejectMessage ?? 'Réception refusée par StockReceiver.'
            );
        }

        $references = [];
        foreach ($request->lines as $index => $line) {
            $references[$line->receiptLineReference] = sprintf('MVT-%s-%d', $request->receiptReference, $index + 1);
        }

        return new StockReceiptResult($references);
    }
}
