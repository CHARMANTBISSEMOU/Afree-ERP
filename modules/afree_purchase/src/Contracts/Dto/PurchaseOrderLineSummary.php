<?php

declare(strict_types=1);

namespace Afree\Purchase\Contracts\Dto;

/**
 * Résumé immuable d'une ligne de commande fournisseur.
 */
final readonly class PurchaseOrderLineSummary
{
    public function __construct(
        public string $id,
        public int $lineNumber,
        public string $productId,
        public string $productSku,
        public string $productName,
        public string $unitCode,
        public string $orderedQty,
        public string $receivedQty,
        public string $remainingQty,
        public string $negotiatedUnitPrice,
        public string $taxRate,
        public string $lineTotalExclTax,
        public string $lineTotalInclTax,
    ) {}
}
