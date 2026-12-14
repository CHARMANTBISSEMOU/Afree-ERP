<?php

declare(strict_types=1);

namespace Afree\Inventory\Domain;

use DomainException;

class InventoryDomainException extends DomainException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        int $code = 0,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }
}
