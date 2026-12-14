<?php

declare(strict_types=1);

namespace Afree\Inventory\Domain;

final class InvalidProductForInventoryException extends InventoryDomainException
{
    public static function notFound(): self
    {
        return new self('inventory.product_not_found', 'Article introuvable dans le catalogue de l’entreprise active.');
    }

    public static function archived(): self
    {
        return new self('inventory.product_archived', 'Cet article est archivé et ne peut pas être sélectionné pour une nouvelle opération.');
    }

    public static function notStockable(): self
    {
        return new self('inventory.product_not_stockable', 'Un service ou article non stockable ne peut pas faire l’objet d’une opération de stock.');
    }
}
