<?php

declare(strict_types=1);

namespace Afree\Purchase\Application\Ports;

use RuntimeException;

/**
 * Levée lorsque StockReceiver refuse d'enregistrer une entrée en stock.
 */
final class StockReceptionRejectedException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
    ) {
        parent::__construct($message);
    }
}
