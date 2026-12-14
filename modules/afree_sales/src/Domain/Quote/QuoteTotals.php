<?php

declare(strict_types=1);

namespace Afree\Sales\Domain\Quote;

final class QuoteTotals
{
    /** @param list<QuoteLineTotals> $lines */
    public function __construct(
        public readonly array $lines,
        public readonly int $subtotalMinor, // HT
        public readonly int $taxMinor,
        public readonly int $totalMinor,    // TTC
    ) {
    }
}
