<?php

declare(strict_types=1);

namespace Afree\Sales\Domain\Quote;

use InvalidArgumentException;

/**
 * Utilitaires de calcul décimal exact sur des entiers (jamais de float).
 *
 * - Quantité : chaîne décimale, 3 décimales max  -> millièmes (int)
 * - Taux (remise, taxe) : chaîne décimale en %, 2 décimales max -> centièmes de % (int)
 */
final class Decimal
{
    /** Convertit "12.345" en entier mis à l'échelle $scale (ex. 3 => 12345). */
    public static function parse(string $value, int $scale, string $label = 'valeur'): int
    {
        $value = trim($value);
        if (!preg_match('/^(\d+)(?:\.(\d+))?$/', $value, $m)) {
            throw new InvalidArgumentException("$label invalide : « $value »");
        }
        $frac = $m[2] ?? '';
        if (strlen($frac) > $scale) {
            if (rtrim(substr($frac, $scale), '0') !== '') {
                throw new InvalidArgumentException("$label : plus de $scale décimales");
            }
            $frac = substr($frac, 0, $scale);
        }
        $frac = str_pad($frac, $scale, '0');
        return (int) ($m[1] . $frac);
    }

    /** Format inverse de parse(). */
    public static function format(int $scaled, int $scale): string
    {
        $neg = $scaled < 0;
        $s = str_pad((string) abs($scaled), $scale + 1, '0', STR_PAD_LEFT);
        $out = $scale > 0 ? substr($s, 0, -$scale) . '.' . substr($s, -$scale) : $s;
        return ($neg ? '-' : '') . $out;
    }

    /** Division entière arrondie « half-up » (valeurs positives). */
    public static function divRound(int $numerator, int $denominator): int
    {
        if ($denominator <= 0 || $numerator < 0) {
            throw new InvalidArgumentException('divRound : opérandes invalides');
        }
        return intdiv($numerator * 2 + $denominator, $denominator * 2);
    }
}
