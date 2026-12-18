<?php

declare(strict_types=1);

namespace Afree\Reporting\Presentation;

use Afree\Reporting\Domain\Report\ReportCurrency;

/** Pure, server-rendered geometry; precise values remain available in the table. */
final class DashboardChart
{
    public const WIDTH = 620;
    public const HEIGHT = 246;
    public const LEFT = 55;
    public const RIGHT = 603;
    public const TOP = 16;
    public const BOTTOM = 212;

    /** @param list<array<string,mixed>> $points
     * @param array<string,string> $legends
     * @return array<string,mixed>
     */
    public static function bars(array $points, array $legends, ?string $currency): array
    {
        $active = array_filter($legends, static function (string $key) use ($points): bool {
            foreach ($points as $p) {
                if (isset($p[$key]) && is_int($p[$key])) {
                    return true;
                }
            }

            return false;
        }, ARRAY_FILTER_USE_KEY);
        $min = 0;
        $max = 0;
        foreach ($points as $p) {
            foreach ($active as $key => $_) {
                if (isset($p[$key]) && is_int($p[$key])) {
                    $min = min($min, $p[$key]);
                    $max = max($max, $p[$key]);
                }
            }
        }

        $base = ['active' => $active, 'hasValue' => $min !== 0 || $max !== 0, 'bars' => [], 'ticks' => [], 'labels' => [], 'zero' => self::BOTTOM];
        if ($active === [] || ($min === 0 && $max === 0)) {
            return $base;
        }

        $step = self::step(((float) $max - $min) / 4);
        $low = floor($min / $step) * $step;
        $high = ceil($max / $step) * $step;
        $y = static fn (float $value): float => self::TOP + (($high - $value) / ($high - $low)) * (self::BOTTOM - self::TOP);
        $zero = $y(0);
        $slot = (self::RIGHT - self::LEFT) / count($points);
        $barWidth = min(24, $slot * .76 / count($active));
        $bars = [];
        $ticks = [];
        $labels = [];

        for ($v = $low; $v <= $high + $step / 20; $v += $step) {
            $ticks[] = ['y' => self::coord($y($v)), 'label' => self::compact($v, $currency)];
        }

        $last = count($points) - 1;
        $shown = $last <= 5 ? range(0, $last) : array_map(static fn (int $i): int => (int) round($last * $i / 5), range(0, 5));
        foreach (array_values($points) as $i => $point) {
            $center = self::LEFT + ($i + .5) * $slot;
            if (in_array($i, $shown, true)) {
                $anchor = $i === 0 ? 'start' : ($i === $last ? 'end' : 'middle');
                $labelX = $anchor === 'start' ? max(self::LEFT - 6, $center - 25)
                    : ($anchor === 'end' ? min(self::RIGHT + 6, $center + 25) : $center);
                $labels[] = [
                    'x' => self::coord($labelX), 'anchor' => $anchor, 'text' => $point['label'],
                ];
            }

            foreach (array_keys($active) as $column => $key) {
                $value = $point[$key] ?? null;
                if (! is_int($value) || $value === 0) {
                    continue;
                }
                $target = $y((float) $value);
                $height = max(1.2, abs($target - $zero));
                $bars[] = [
                    'key' => $key, 'x' => self::coord($center + ($column - count($active) / 2) * $barWidth + .35),
                    'y' => self::coord($value > 0 ? $zero - $height : $zero),
                    'width' => self::coord(max(.9, $barWidth - .7)), 'height' => self::coord($height),
                    'title' => $point['label'].' · '.$active[$key].' : '.self::value($value, $currency),
                ];
            }
        }

        return array_replace($base, ['bars' => $bars, 'ticks' => $ticks, 'labels' => $labels, 'zero' => self::coord($zero)]);
    }

    public static function value(?int $value, ?string $currency = null): string
    {
        if ($value === null) {
            return __('reporting::reporting.states.unavailable');
        }

        $decimal = $currency === null ? (string) $value : ReportCurrency::decimal($value, $currency);
        [$whole, $fraction] = array_pad(explode('.', $decimal, 2), 2, '');
        $whole = preg_replace('/\B(?=(\d{3})+(?!\d))/', "\u{202F}", $whole) ?? $whole;

        return $whole.($fraction === '' ? '' : ','.$fraction).($currency === null ? '' : ' '.$currency);
    }

    private static function step(float $target): float
    {
        if ($target <= 1) {
            return 1.0;
        }
        $unit = 10 ** floor(log10($target));
        foreach ([1, 2, 2.5, 5, 10] as $step) {
            if ($step * $unit >= $target) {
                return max(1.0, ceil($step * $unit));
            }
        }

        return $unit * 10;
    }

    private static function compact(float $minor, ?string $currency): string
    {
        $amount = $currency !== null && ! in_array($currency, ['XAF', 'XOF'], true) ? $minor / 100 : $minor;
        $scale = 1;
        $suffix = '';
        foreach ([1_000_000_000 => ' Md', 1_000_000 => ' M', 1_000 => ' k'] as $factor => $unit) {
            if (abs($amount) >= $factor) {
                $scale = $factor;
                $suffix = $unit;
                break;
            }
        }
        $decimals = ($amount / $scale) === floor($amount / $scale) ? 0 : ($scale === 1 && $currency !== null ? 2 : 1);

        return number_format($amount / $scale, $decimals, ',', "\u{202F}").$suffix;
    }

    private static function coord(float $value): float
    {
        return round($value, 2);
    }
}
