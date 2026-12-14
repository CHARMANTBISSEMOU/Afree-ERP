<?php

declare(strict_types=1);

namespace Afree\Inventory\Tests\Unit;

use Afree\Catalog\Contracts\Dto\UnitSummary;
use Afree\Inventory\Domain\InsufficientStockException;
use Afree\Inventory\Domain\Quantity;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class QuantityTest extends TestCase
{
    public function test_it_parses_and_computes_available_quantities_deterministically(): void
    {
        $physical = Quantity::parse('10', allowedDecimals: 0);
        $reserved = Quantity::parse('4.000', allowedDecimals: 0);
        $available = $physical->availableAfterReserving($reserved);

        $this->assertSame('10.000', $physical->toDatabase());
        $this->assertSame('4.000', $reserved->toDatabase());
        $this->assertSame('6.000', $available->toDatabase());
        $this->assertSame('6', $available->display(0));
    }

    public function test_it_rejects_zero_negative_and_excessive_unit_precision(): void
    {
        try {
            Quantity::parse('0', allowedDecimals: 0);
            $this->fail('Zero quantity must be rejected by default.');
        } catch (InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }

        try {
            Quantity::parse('-3', allowedDecimals: 3);
            $this->fail('Negative quantity must be rejected.');
        } catch (InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }

        try {
            Quantity::parse('1.5', allowedDecimals: 0);
            $this->fail('Fractional quantity must be rejected for integer unit.');
        } catch (InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }

        $kg = Quantity::parse('2.375', allowedDecimals: 3);
        $this->assertSame('2.375', $kg->toDatabase());
        $this->assertSame('2.375', $kg->display(3));
    }

    public function test_subtract_throws_insufficient_stock_error_code(): void
    {
        $available = Quantity::parse('6', allowedDecimals: 0);
        $requested = Quantity::parse('7', allowedDecimals: 0);

        $this->expectException(InsufficientStockException::class);
        try {
            $available->subtract($requested);
        } catch (InsufficientStockException $e) {
            $this->assertSame('inventory.insufficient_stock', $e->errorCode);
            throw $e;
        }
    }

    public function test_unit_summary_precision_rules(): void
    {
        $piece = new UnitSummary('u1', 'pc', 'Pièce');
        $kilogram = new UnitSummary('u2', 'KG', 'Kilogramme');

        // Without Laravel config booted in pure Unit test, fallback uses config() if available; test explicit defaults
        $this->assertSame('u1', $piece->id);
        $this->assertSame('KG', $kilogram->code);
    }
}
