<?php

declare(strict_types=1);

namespace Afree\Reporting\Tests\Unit\Report;

use Afree\Reporting\Presentation\DashboardChart;
use Tests\TestCase;

final class DashboardChartTest extends TestCase
{
    public function test_bars_preserve_zero_baseline_and_do_not_draw_unavailable_values(): void
    {
        $points = [
            ['label' => '14/12', 'orders' => null, 'received' => -1200, 'invoiced' => 0],
            ['label' => '15/12', 'orders' => null, 'received' => 2200, 'invoiced' => 3600],
        ];
        $chart = DashboardChart::bars($points, ['orders' => 'Commandes', 'invoiced' => 'Facturé', 'received' => 'Encaissé'], 'EUR');

        self::assertSame(['invoiced' => 'Facturé', 'received' => 'Encaissé'], $chart['active']);
        self::assertCount(3, $chart['bars']);
        self::assertSame($chart['zero'], $chart['bars'][0]['y']);
        self::assertLessThan($chart['zero'], $chart['bars'][1]['y']);
        self::assertStringContainsString('-12,00 EUR', $chart['bars'][0]['title']);
        self::assertSame('1 200,34 EUR', DashboardChart::value(120034, 'EUR'));
        self::assertSame('8 500 XAF', DashboardChart::value(8500, 'XAF'));
    }

    public function test_true_zero_and_missing_source_remain_distinct(): void
    {
        $chart = DashboardChart::bars([['label' => '15/12', 'orders' => 0, 'received' => null]],
            ['orders' => 'Commandes', 'received' => 'Encaissé'], null);

        self::assertSame(['orders' => 'Commandes'], $chart['active']);
        self::assertFalse($chart['hasValue']);
        self::assertSame([], $chart['bars']);
        self::assertSame('0', DashboardChart::value(0));
        self::assertSame('Données indisponibles', DashboardChart::value(null));
    }
}
