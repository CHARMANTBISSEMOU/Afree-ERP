<?php

declare(strict_types=1);

namespace Afree\Purchase\Application\Ports;

/**
 * Implémentation par défaut tant que le module Stocks n'est pas raccordé à Achats.
 */
final class UnavailableStockReceiver implements StockReceiver
{
    public function receive(string $organizationId, StockReceiptRequest $request): StockReceiptResult
    {
        throw new StockReceptionRejectedException(
            'purchase.stock_receiver_unavailable',
            'Le service de réception en stock (StockReceiver) est indisponible.'
        );
    }
}
