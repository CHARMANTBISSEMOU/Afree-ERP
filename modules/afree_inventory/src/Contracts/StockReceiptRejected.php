<?php

declare(strict_types=1);

namespace Afree\Inventory\Contracts;

use RuntimeException;

final class StockReceiptRejected extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }
}
