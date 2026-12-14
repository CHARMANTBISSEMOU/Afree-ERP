<?php

declare(strict_types=1);

namespace Afree\Sales\Domain\Quote;

/** Totaux d'une ligne, en unités mineures. */
final class QuoteLineTotals
{
    public function __construct(
        public readonly int $grossMinor,    // prix x quantité
        public readonly int $discountMinor,
        public readonly int $netMinor,      // HT de ligne
        public readonly int $taxMinor,
        public readonly int $totalMinor,    // TTC de ligne
    ) {
    }
}
