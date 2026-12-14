<?php

declare(strict_types=1);

namespace Afree\Reporting\Tests\Unit\Contracts;

use Afree\Reporting\Contracts\Dto\KpiDto;
use PHPUnit\Framework\TestCase;

final class KpiDtoTest extends TestCase
{
    public function test_kpi_dto_stores_its_values(): void
    {
        $kpi = new KpiDto(
            key: 'sales_total',
            label: 'Total des ventes',
            value: 1500,
            unit: 'XAF',
            description: 'Montant total des ventes',
        );

        self::assertSame('sales_total', $kpi->key);
        self::assertSame('Total des ventes', $kpi->label);
        self::assertSame(1500, $kpi->value);
        self::assertSame('XAF', $kpi->unit);
        self::assertSame('Montant total des ventes', $kpi->description);
    }
}