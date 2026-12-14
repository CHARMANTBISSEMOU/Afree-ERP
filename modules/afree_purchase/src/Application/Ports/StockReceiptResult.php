<?php

declare(strict_types=1);

namespace Afree\Purchase\Application\Ports;

/**
 * Références de mouvements retournées par StockReceiver après validation.
 */
final readonly class StockReceiptResult
{
    /**
     * @param  array<string, string>  $movementReferences  Map receipt_line_reference => stock_movement_reference
     */
    public function __construct(
        public array $movementReferences,
    ) {}
}
