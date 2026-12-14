<?php

declare(strict_types=1);

namespace Afree\Purchase\Domain;

use InvalidArgumentException;

/**
 * Calculs décimaux exacts pour les montants et quantités du module Achats.
 */
final class MoneyCalculator
{
    public static function format(string $value, int $scale = 2): string
    {
        $normalized = self::normalize($value);

        return bcadd($normalized, '0', $scale);
    }

    /**
     * @return array{excl_tax: string, tax: string, incl_tax: string}
     */
    public static function lineTotals(string $orderedQty, string $unitPrice, string $taxRate): array
    {
        $qty = self::normalize($orderedQty);
        $price = self::normalize($unitPrice);
        $rate = self::normalize($taxRate);

        if (bccomp($qty, '0', 3) <= 0) {
            throw new InvalidArgumentException('La quantité commandée doit être strictement positive.');
        }
        if (bccomp($price, '0', 2) < 0) {
            throw new InvalidArgumentException('Le prix unitaire négocié ne peut pas être négatif.');
        }
        if (bccomp($rate, '0', 4) < 0) {
            throw new InvalidArgumentException('Le taux de taxe ne peut pas être négatif.');
        }

        $exclTax = bcmul($qty, $price, 2);
        $tax = bcmul($exclTax, bcdiv($rate, '100', 6), 2);
        $inclTax = bcadd($exclTax, $tax, 2);

        return [
            'excl_tax' => $exclTax,
            'tax' => $tax,
            'incl_tax' => $inclTax,
        ];
    }

    public static function normalize(string $value): string
    {
        $trimmed = str_replace(',', '.', trim($value));
        if ($trimmed === '' || ! preg_match('/^-?\d+(?:\.\d+)?$/', $trimmed)) {
            throw new InvalidArgumentException('Valeur numérique invalide : '.$value);
        }

        return $trimmed;
    }
}
