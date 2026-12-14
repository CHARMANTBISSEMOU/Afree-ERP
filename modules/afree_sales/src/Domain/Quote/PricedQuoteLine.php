<?php

declare(strict_types=1);

namespace Afree\Sales\Domain\Quote;

/** Ligne de devis prête à enregistrer : copie des données article et totaux exacts (unités mineures). */
final readonly class PricedQuoteLine
{
    public function __construct(
        public string $productId,
        public string $sku,
        public string $label,
        public string $type,
        public string $unit,
        public string $currency,
        public int $unitPriceMinor,
        public string $taxPercent,
        public string $quantity,
        public string $discountPercent,
        public QuoteLineTotals $totals,
        public ?string $lineId = null, // renseigné quand la ligne vient de la base
    ) {}
}
