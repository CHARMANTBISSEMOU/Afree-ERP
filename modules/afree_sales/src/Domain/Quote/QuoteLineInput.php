<?php

declare(strict_types=1);

namespace Afree\Sales\Domain\Quote;

/** Ligne de devis en entrée du calcul. Prix en unités mineures de la devise. */
final class QuoteLineInput
{
    public function __construct(
        public readonly int $unitPriceMinor,
        public readonly string $quantity,        // ex. "5" ou "2.500"
        public readonly string $discountPercent = '0', // ex. "10" ou "7.50"
        public readonly string $taxPercent = '0',      // ex. "19.25"
    ) {
    }
}
