<?php

declare(strict_types=1);

namespace Afree\Sales\Contracts\Dto;

/** Instantané d’une ligne de devis ou de commande. */
final readonly class LineData
{
    public function __construct(
        public string $lineId,
        public string $productId,
        public string $sku,
        public string $label,
        public string $type,
        public string $unit,
        public string $quantity,
        public string $unitPrice,
        public string $discountPercent,
        public string $taxRate,
        public string $totalExclTax,
        public string $totalTax,
        public string $totalInclTax,
    ) {
        Decimal::assert($this->quantity, $this->unitPrice, $this->discountPercent, $this->taxRate, $this->totalExclTax, $this->totalTax, $this->totalInclTax);
    }
}
