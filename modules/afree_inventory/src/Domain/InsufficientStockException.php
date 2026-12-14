<?php

declare(strict_types=1);

namespace Afree\Inventory\Domain;

final class InsufficientStockException extends InventoryDomainException
{
    public function __construct(string $message = 'Stock disponible insuffisant pour cette opération.')
    {
        parent::__construct('inventory.insufficient_stock', $message);
    }
}
