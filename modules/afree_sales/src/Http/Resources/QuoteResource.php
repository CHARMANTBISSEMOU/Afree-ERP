<?php

declare(strict_types=1);

namespace Afree\Sales\Http\Resources;

use Afree\Sales\Domain\Quote\Money;
use Afree\Sales\Domain\Quote\Quote;

/** Représentation JSON d'un devis : montants en chaînes décimales exactes. */
final class QuoteResource
{
    /** @return array<string, mixed> */
    public static function make(Quote $q): array
    {
        $c = $q->currency;
        $lines = [];
        foreach ($q->lines() as $i => $l) {
            $lines[] = [
                'position' => $i + 1,
                'product_id' => $l->productId,
                'sku' => $l->sku,
                'label' => $l->label,
                'unit' => $l->unit,
                'quantity' => $l->quantity,
                'unit_price' => Money::toDecimal($l->unitPriceMinor, $c),
                'discount_percent' => $l->discountPercent,
                'tax_percent' => $l->taxPercent,
                'total_excl_tax' => Money::toDecimal($l->totals->netMinor, $c),
                'total_tax' => Money::toDecimal($l->totals->taxMinor, $c),
                'total_incl_tax' => Money::toDecimal($l->totals->totalMinor, $c),
            ];
        }

        return [
            'id' => $q->id,
            'number' => $q->number,
            'status' => $q->status()->value,
            'customer' => ['id' => $q->customer->customerId, 'reference' => $q->customer->reference, 'name' => $q->customer->name],
            'issued_on' => $q->issuedOn()->format('Y-m-d'),
            'valid_until' => $q->validUntil()->format('Y-m-d'),
            'currency' => $c,
            'total_excl_tax' => Money::toDecimal($q->totals()->subtotalMinor, $c),
            'total_tax' => Money::toDecimal($q->totals()->taxMinor, $c),
            'total_incl_tax' => Money::toDecimal($q->totals()->totalMinor, $c),
            'notes' => $q->notes(),
            'accepted_at' => $q->acceptedAt()?->format(DATE_ATOM),
            'refused_at' => $q->refusedAt()?->format(DATE_ATOM),
            'lines' => $lines,
        ];
    }
}
