<?php

declare(strict_types=1);

namespace Afree\Purchase\Application\Ports;

/**
 * Port vers le module Stocks pour enregistrer les réceptions de commandes fournisseurs.
 */
interface StockReceiver
{
    /**
     * @throws StockReceptionRejectedException
     */
    public function receive(string $organizationId, StockReceiptRequest $request): StockReceiptResult;
}
