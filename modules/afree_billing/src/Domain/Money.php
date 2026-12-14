<?php

declare(strict_types=1);

namespace Afree\Billing\Domain;

use Afree\Billing\Contracts\Exceptions\BillingException;

/**
 * Calculs et formatage monétaires exacts en unités mineures (entiers uniquement, jamais de float).
 */
final class Money
{
    /** @return array<string, array{precision: int, symbol: string, label: string}> */
    public static function currencies(): array
    {
        if (function_exists('app') && app()->bound('config')) {
            $configured = config('billing.currencies');
            if (is_array($configured) && $configured !== []) {
                return $configured;
            }
        }

        return [
            'XAF' => ['precision' => 0, 'symbol' => 'FCFA', 'label' => 'Franc CFA (XAF)'],
            'XOF' => ['precision' => 0, 'symbol' => 'FCFA', 'label' => 'Franc CFA (XOF)'],
            'EUR' => ['precision' => 2, 'symbol' => '€', 'label' => 'Euro (EUR)'],
            'USD' => ['precision' => 2, 'symbol' => '$', 'label' => 'Dollar US (USD)'],
        ];
    }

    public static function normalizeCurrency(string $currency): string
    {
        $code = strtoupper(trim($currency));
        if (! array_key_exists($code, self::currencies())) {
            throw BillingException::invalid('Devise non prise en charge : '.$currency);
        }

        return $code;
    }

    public static function precision(string $currency): int
    {
        $code = self::normalizeCurrency($currency);

        return (int) (self::currencies()[$code]['precision'] ?? 0);
    }

    public static function symbol(string $currency): string
    {
        $code = strtoupper(trim($currency));

        return (string) (self::currencies()[$code]['symbol'] ?? $code);
    }

    public static function format(int $minorUnits, string $currency): string
    {
        $precision = self::precision(self::normalizeCurrency($currency));
        $symbol = self::symbol($currency);
        $sign = $minorUnits < 0 ? '-' : '';
        $abs = abs($minorUnits);

        if ($precision === 0) {
            return $sign.number_format($abs, 0, ',', ' ').' '.$symbol;
        }

        $scale = 10 ** $precision;
        $major = intdiv($abs, $scale);
        $minor = $abs % $scale;

        return $sign.number_format($major, 0, ',', ' ').','.str_pad((string) $minor, $precision, '0', STR_PAD_LEFT).' '.$symbol;
    }

    public static function toDecimalString(int $minorUnits, string $currency): string
    {
        $precision = self::precision(self::normalizeCurrency($currency));
        $sign = $minorUnits < 0 ? '-' : '';
        $abs = abs($minorUnits);

        if ($precision === 0) {
            return $sign.(string) $abs;
        }

        $scale = 10 ** $precision;
        $major = intdiv($abs, $scale);
        $minor = $abs % $scale;

        return $sign.$major.'.'.str_pad((string) $minor, $precision, '0', STR_PAD_LEFT);
    }

    public static function parseToMinorUnits(string|int $input, string $currency): int
    {
        $code = self::normalizeCurrency($currency);
        $precision = self::precision($code);

        if (is_int($input)) {
            return $precision === 0 ? $input : $input * (10 ** $precision);
        }

        $raw = str_replace(["\u{00A0}", "\u{202F}", ' ', '_'], '', trim($input));
        $raw = str_replace(',', '.', $raw);

        if ($raw === '' || ! preg_match('/^(-?)(\d+)(?:\.(\d+))?$/D', $raw, $matches)) {
            throw BillingException::invalid('Montant invalide : '.$input);
        }

        $negative = $matches[1] === '-';
        $whole = $matches[2];
        $fraction = $matches[3] ?? '';

        if ($precision === 0) {
            if ($fraction !== '' && preg_match('/[1-9]/', $fraction) === 1) {
                throw BillingException::invalid("La devise {$code} n’accepte pas de décimales.");
            }
            $value = (int) $whole;

            return $negative ? -$value : $value;
        }

        if (strlen($fraction) > $precision) {
            throw BillingException::invalid("Trop de décimales pour la devise {$code} (max {$precision}).");
        }

        $value = ((int) $whole * (10 ** $precision)) + (int) str_pad($fraction, $precision, '0', STR_PAD_RIGHT);

        return $negative ? -$value : $value;
    }
}
