<?php

declare(strict_types=1);

namespace Afree\Sales\Contracts\Dto;

/** Prix et taxe de la commande, mais quantité de ce bon seulement. */
final readonly class DeliveredLine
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
    ) {
        Decimal::assert($quantity, $unitPrice, $discountPercent, $taxRate);
    }

    public static function fromOrderLine(LineData $line, string $quantity): self
    {
        return new self(
            $line->lineId, $line->productId, $line->sku, $line->label, $line->type,
            $line->unit, $quantity, $line->unitPrice, $line->discountPercent, $line->taxRate,
        );
    }
}
