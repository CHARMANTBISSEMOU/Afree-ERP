<?php

declare(strict_types=1);

namespace Afree\Sales\Tests\Unit;

use Afree\Sales\Domain\Quote\Money;
use PHPUnit\Framework\TestCase;

final class MoneyTest extends TestCase
{
    public function test_xaf_sans_decimale(): void
    {
        $this->assertSame('6750.0000', Money::toDecimal(6750, 'XAF'));
        $this->assertSame(6750, Money::toMinor('6750.0000', 'XAF'));
        $this->assertSame(1500, Money::toMinor('1500', 'XAF'));
    }

    public function test_eur_deux_decimales(): void
    {
        $this->assertSame('12.5000', Money::toDecimal(1250, 'EUR'));
        $this->assertSame(1250, Money::toMinor('12.50', 'EUR'));
        $this->assertSame(5, Money::toMinor(Money::toDecimal(5, 'EUR'), 'EUR'));
    }

    public function test_arrondi_demi_superieur_a_la_plus_petite_unite(): void
    {
        $this->assertSame(1501, Money::toMinor('1500.5000', 'XAF'));
        $this->assertSame(1500, Money::toMinor('1500.4999', 'XAF'));
        $this->assertSame(1251, Money::toMinor('12.505', 'EUR'));
    }

    public function test_zero_et_petits_montants(): void
    {
        $this->assertSame('0.0000', Money::toDecimal(0, 'XAF'));
        $this->assertSame('0.0500', Money::toDecimal(5, 'EUR'));
    }
}
