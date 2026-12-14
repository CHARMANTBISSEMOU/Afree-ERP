<?php
declare(strict_types=1);

namespace Afree\Inventory\Domain;

use RuntimeException;

final class InventoryException extends RuntimeException
{
    public function __construct(public readonly string $errorCode, string $message, public readonly int $status = 422)
    {
        parent::__construct($message);
    }
}