<?php

declare(strict_types=1);

namespace Afree\Sales\Domain\Quote;

use InvalidArgumentException;

/**
 * Calcul exact des devis : remise puis taxe par ligne, arrondi half-up
 * à l'unité mineure, totaux = somme des lignes (HT, taxe, TTC cohérents).
 */
final class QuoteCalculator
{
    private const QTY_SCALE = 3;   // millièmes
    private const RATE_SCALE = 2;  // centièmes de %

    public function line(QuoteLineInput $in): QuoteLineTotals
    {
        if ($in->unitPriceMinor < 0) {
            throw new InvalidArgumentException('Prix unitaire négatif');
        }
        $qty = Decimal::parse($in->quantity, self::QTY_SCALE, 'Quantité');
        if ($qty <= 0) {
            throw new InvalidArgumentException('La quantité doit être positive');
        }
        $disc = Decimal::parse($in->discountPercent, self::RATE_SCALE, 'Remise');
        if ($disc > 10000) {
            throw new InvalidArgumentException('Remise supérieure à 100 %');
        }
        $tax = Decimal::parse($in->taxPercent, self::RATE_SCALE, 'Taxe');

        $gross = Decimal::divRound($in->unitPriceMinor * $qty, 1000);
        $discount = Decimal::divRound($gross * $disc, 10000);
        $net = $gross - $discount;
        $taxAmount = Decimal::divRound($net * $tax, 10000);

        return new QuoteLineTotals($gross, $discount, $net, $taxAmount, $net + $taxAmount);
    }

    /** @param list<QuoteLineInput> $inputs */
    public function quote(array $inputs): QuoteTotals
    {
        $lines = array_map(fn (QuoteLineInput $l) => $this->line($l), $inputs);
        $ht = array_sum(array_map(fn (QuoteLineTotals $l) => $l->netMinor, $lines));
        $tax = array_sum(array_map(fn (QuoteLineTotals $l) => $l->taxMinor, $lines));

        return new QuoteTotals($lines, $ht, $tax, $ht + $tax);
    }
}
