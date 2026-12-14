<?php

declare(strict_types=1);

namespace Afree\Reporting\Tests\Unit\Contracts;

use Afree\Reporting\Contracts\Dto\KpiDto;
use Afree\Reporting\Contracts\Events\KpiReported;
use PHPUnit\Framework\TestCase;

final class KpiReportedTest extends TestCase
{
    public function test_event_contains_source_module_and_kpi(): void
    {
        $kpi = new KpiDto(
            key: 'sales_total',
            label: 'Total des ventes',
            value: 1500,
            unit: 'XAF',
        );

        $event = new KpiReported('afree_sales', $kpi);

        self::assertSame('afree_sales', $event->sourceModule);
        self::assertSame($kpi, $event->kpi);
    }
}