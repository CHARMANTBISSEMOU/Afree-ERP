<?php
declare(strict_types=1);

namespace Afree\Sales\Tests\Unit;

use Afree\Sales\Application\QuoteToOrderConverter;
use Afree\Sales\Contracts\Dto\BillingStatus;
use Afree\Sales\Contracts\Dto\LineData;
use Afree\Sales\Contracts\Dto\OrderData;
use Afree\Sales\Contracts\Dto\OrderStatus;
use Afree\Sales\Contracts\Dto\QuoteData;
use Afree\Sales\Contracts\Dto\QuoteStatus;
use Afree\Sales\Contracts\Exceptions\SalesException;
use PHPUnit\Framework\TestCase;

final class QuoteToOrderConverterTest extends TestCase
{
    private function makeQuote(QuoteStatus $status, string $validUntil = '2099-12-31'): QuoteData
    {
        return new QuoteData(
            id: 'quote-1',
            organizationId: 'org-1',
            number: 'DEV-001',
            customerId: 'cust-1',
            status: $status,
            validUntil: $validUntil,
            currency: 'XAF',
            totalExclTax: '100.00',
            totalTax: '19.25',
            totalInclTax: '119.25',
            lines: [
                new LineData(
                    lineId: 'line-1',
                    productId: 'prod-1',
                    sku: 'CAH-001',
                    label: 'Cahier',
                    type: 'product',
                    unit: 'piece',
                    quantity: '5.000',
                    unitPrice: '20.00',
                    discountPercent: '0.000',
                    taxRate: '19.250',
                    totalExclTax: '100.00',
                    totalTax: '19.25',
                    totalInclTax: '119.25',
                ),
            ],
        );
    }

    public function testAcceptedQuoteConvertsToDraftOrder(): void
    {
        $order = QuoteToOrderConverter::convert(
            $this->makeQuote(QuoteStatus::Accepted),
            'order-1',
            'CMD-001'
        );

        $this->assertSame(OrderStatus::Draft, $order->status);
        $this->assertSame(BillingStatus::NotInvoiced, $order->billingStatus);
        $this->assertSame('quote-1', $order->quoteId);
        $this->assertSame('100.00', $order->totalExclTax);
        $this->assertSame(['line-1' => '0.000'], $order->deliveredQuantities);
    }

    public function testReplayReturnsExistingOrder(): void
    {
        $first = QuoteToOrderConverter::convert(
            $this->makeQuote(QuoteStatus::Accepted),
            'order-1',
            'CMD-001'
        );

        $second = QuoteToOrderConverter::convert(
            $this->makeQuote(QuoteStatus::Accepted),
            'order-2',
            'CMD-002',
            $first
        );

        // Même commande, pas une deuxième.
        $this->assertSame('order-1', $second->id);
        $this->assertSame('CMD-001', $second->number);
    }

    public function testRefusedQuoteCannotConvert(): void
    {
        $this->expectException(SalesException::class);
        QuoteToOrderConverter::convert(
            $this->makeQuote(QuoteStatus::Refused),
            'order-1',
            'CMD-001'
        );
    }

    public function testExpiredQuoteCannotConvert(): void
    {
        $this->expectException(SalesException::class);
        QuoteToOrderConverter::convert(
            $this->makeQuote(QuoteStatus::Expired),
            'order-1',
            'CMD-001'
        );
    }

    public function testAcceptedButOutdatedQuoteCannotConvert(): void
    {
        $this->expectException(SalesException::class);
        QuoteToOrderConverter::convert(
            $this->makeQuote(QuoteStatus::Accepted, '2020-01-01'),
            'order-1',
            'CMD-001'
        );
    }
}
