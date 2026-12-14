<?php

declare(strict_types=1);

namespace Afree\Sales\Tests\Unit;

use Afree\Sales\Application\Services\DeliveryQuantityCalculator;
use Afree\Sales\Contracts\Dto\BillingStatus;
use Afree\Sales\Contracts\Dto\LineData;
use Afree\Sales\Contracts\Dto\OrderData;
use Afree\Sales\Contracts\Dto\OrderStatus;
use Afree\Sales\Contracts\Exceptions\SalesException;
use PHPUnit\Framework\TestCase;

final class DeliveryQuantityCalculatorTest extends TestCase
{
    private function order(
        OrderStatus $status = OrderStatus::Validated,
        array $delivered = [],
    ): OrderData {
        return new OrderData(
            id: 'order-1',
            organizationId: 'org-1',
            number: 'CMD-001',
            customerId: 'customer-1',
            quoteId: null,
            status: $status,
            billingStatus: BillingStatus::NotInvoiced,
            currency: 'XAF',
            totalExclTax: '5000',
            totalTax: '0',
            totalInclTax: '5000',
            lines: [
                new LineData(
                    lineId: 'line-1',
                    productId: 'product-1',
                    sku: 'CAH-001',
                    label: 'Cahier',
                    type: 'product',
                    unit: 'piece',
                    quantity: '5',
                    unitPrice: '1000',
                    discountPercent: '0',
                    taxRate: '0',
                    totalExclTax: '5000',
                    totalTax: '0',
                    totalInclTax: '5000',
                ),
            ],
            deliveredQuantities: $delivered,
        );
    }

    public function test_it_calculates_a_partial_delivery(): void
    {
        $result = (new DeliveryQuantityCalculator())->calculate(
            $this->order(),
            ['line-1' => '3'],
        );

        $this->assertSame('5', $result['line-1']['ordered']);
        $this->assertSame('0', $result['line-1']['delivered']);
        $this->assertSame('5', $result['line-1']['remaining']);
        $this->assertSame('3', $result['line-1']['to_deliver']);
    }

    public function test_it_calculates_the_final_delivery_quantity(): void
    {
        $result = (new DeliveryQuantityCalculator())->calculate(
            $this->order(OrderStatus::PartiallyDelivered, ['line-1' => '3']),
            ['line-1' => '2'],
        );

        $this->assertSame('2', $result['line-1']['remaining']);
        $this->assertSame('2', $result['line-1']['to_deliver']);
    }

    public function test_it_rejects_a_quantity_above_the_remaining_quantity(): void
    {
        $this->expectException(SalesException::class);

        (new DeliveryQuantityCalculator())->calculate(
            $this->order(OrderStatus::PartiallyDelivered, ['line-1' => '3']),
            ['line-1' => '3'],
        );
    }

    public function test_it_rejects_an_empty_delivery_request(): void
    {
        $this->expectException(SalesException::class);

        (new DeliveryQuantityCalculator())->calculate(
            $this->order(),
            [],
        );
    }

    public function test_it_rejects_a_line_that_does_not_belong_to_the_order(): void
    {
        $this->expectException(SalesException::class);

        (new DeliveryQuantityCalculator())->calculate(
            $this->order(),
            ['unknown-line' => '1'],
        );
    }

    public function test_it_rejects_a_delivery_for_a_draft_order(): void
    {
        $this->expectException(SalesException::class);

        (new DeliveryQuantityCalculator())->calculate(
            $this->order(OrderStatus::Draft),
            ['line-1' => '1'],
        );
    }

    public function test_it_rejects_a_zero_delivery_quantity(): void
    {
        $this->expectException(SalesException::class);

        (new DeliveryQuantityCalculator())->calculate(
            $this->order(),
            ['line-1' => '0'],
        );
    }

    public function test_it_rejects_a_negative_delivery_quantity(): void
    {
        $this->expectException(SalesException::class);

        (new DeliveryQuantityCalculator())->calculate(
            $this->order(),
            ['line-1' => '-1'],
        );
    }
}
