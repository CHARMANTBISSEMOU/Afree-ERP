<?php

declare(strict_types=1);

namespace Afree\Sales\Domain\Quote;

/**
 * Conversion exacte entre les unités mineures du domaine (ex. 6750 francs XAF, 1250 centimes EUR)
 * et les chaînes décimales à 4 chiffres de la base et des contrats. Jamais de float.
 */
final class Money
{
    /** Décimales de la plus petite unité par devise (défaut : 2). */
    private const DECIMALS = ['XAF' => 0, 'XOF' => 0, 'JPY' => 0];

    public static function decimals(string $currency): int
    {
        return self::DECIMALS[$currency] ?? 2;
    }

    public static function toDecimal(int $minor, string $currency): string
    {
        return Decimal::format($minor * 10 ** (4 - self::decimals($currency)), 4);
    }

    /** Lit un montant décimal (jusqu'à 4 chiffres) et l'arrondit (demi supérieur) à la plus petite unité. */
    public static function toMinor(string $amount, string $currency): int
    {
        return Decimal::divRound(Decimal::parse($amount, 4, 'montant'), 10 ** (4 - self::decimals($currency)));
    }
}
