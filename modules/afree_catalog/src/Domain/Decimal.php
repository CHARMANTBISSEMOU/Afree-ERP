<?php
declare(strict_types=1);

namespace Afree\Catalog\Domain;

use InvalidArgumentException;

final class Decimal
{
    public static function units(string $value, int $scale): int
    {
        if (!in_array($scale, [2, 3], true) || !preg_match('/^\d{1,10}(?:\.\d{1,'.$scale.'})?$/D', $value)) {
            throw new InvalidArgumentException('Nombre décimal non valide.');
        }
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        return (int)$whole * (10 ** $scale) + (int)str_pad($fraction, $scale, '0');
    }

    public static function fixed(int $value, int $scale): string
    {
        $factor = 10 ** $scale;
        return intdiv($value, $factor).'.'.str_pad((string)($value % $factor), $scale, '0', STR_PAD_LEFT);
    }

    public static function format(string $value, int $scale): string
    {
        return self::fixed(self::units($value, $scale), $scale);
    }

    private static function taxUnits(string $amount, string $rate): int
    {
        $rateUnits = self::units($rate, 3);
        if ($rateUnits > 999999) {
            throw new InvalidArgumentException('Taux hors limites.');
        }
        return intdiv(self::units($amount, 2) * $rateUnits + 50000, 100000);
    }

    public static function tax(string $amount, string $rate): string
    {
        return self::fixed(self::taxUnits($amount, $rate), 2);
    }

    public static function includingTax(string $amount, string $rate, string $currency): string
    {
        return self::fixed(self::units($amount, 2) + self::taxUnits($amount, $rate), 2);
    }
}
