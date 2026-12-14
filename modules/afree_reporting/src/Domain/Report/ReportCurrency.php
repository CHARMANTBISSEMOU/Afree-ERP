<?php

declare(strict_types=1);

namespace Afree\Reporting\Domain\Report;

final class ReportCurrency
{
    public static function normalize(string $currency): string
    {
        $code = strtoupper(trim($currency));

        return $code === 'FCFA' ? 'XAF' : $code;
    }

    public static function minorUnits(string $decimal, string $currency): int
    {
        // Ventes fournit des décimaux en unité majeure ; Facturation publie des entiers en unité mineure.
        $scale = self::scale($currency);
        $scaled = bcmul($decimal, (string) (10 ** $scale), 4);

        return (int) bcadd($scaled, '0.5', 0);
    }

    public static function decimal(int $minorUnits, string $currency): string
    {
        $scale = self::scale($currency);

        return bcdiv((string) $minorUnits, (string) (10 ** $scale), $scale);
    }

    private static function scale(string $currency): int
    {
        return in_array(self::normalize($currency), ['XAF', 'XOF'], true) ? 0 : 2;
    }
}
