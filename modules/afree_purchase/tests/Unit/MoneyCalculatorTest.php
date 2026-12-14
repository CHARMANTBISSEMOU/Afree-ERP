<?php

declare(strict_types=1);

namespace Afree\Purchase\Tests\Unit;

use Afree\Purchase\Domain\MoneyCalculator;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class MoneyCalculatorTest extends TestCase
{
    public function test_line_totals_compute_excl_tax_and_incl_tax(): void
    {
        $totals = MoneyCalculator::lineTotals('3.000', '1000.00', '19.2500');

        $this->assertSame('3000.00', $totals['excl_tax']);
        $this->assertSame('577.50', $totals['tax']);
        $this->assertSame('3577.50', $totals['incl_tax']);
    }

    public function test_non_positive_quantity_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        MoneyCalculator::lineTotals('0', '1000', '0');
    }
}
