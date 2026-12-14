<?php

declare(strict_types=1);

namespace Afree\Billing\Tests\Feature;

use Afree\Billing\Contracts\Events\InvoiceIssued;
use Afree\Billing\Contracts\Services\InvoiceIssuer;
use Afree\Partners\Contracts\Dto\AddressSummary;
use Afree\Partners\Contracts\Exceptions\PartnerNotFound;
use Afree\Partners\Contracts\Services\CustomerQuery;
use Afree\Partners\Testing\InMemoryCustomerQuery;
use Afree\Partners\Testing\InMemoryPartnerStore;
use Afree\Sales\Contracts\Dto\BillingStatus;
use Afree\Sales\Contracts\Dto\LineData;
use Afree\Sales\Contracts\Dto\OrderData;
use Afree\Sales\Contracts\Dto\OrderStatus;
use Afree\Sales\Contracts\Exceptions\SalesException;
use Afree\Sales\Contracts\Services\OrderQuery;
use Afree\Sales\Contracts\Services\OrderStatusUpdater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\TestCase;

final class IssueInvoiceFromDeliveredOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_delivered_order_is_invoiced_once_and_status_is_returned_to_sales(): void
    {
        $organizationId = (string) Str::uuid7();
        $order = $this->order($organizationId, OrderStatus::Delivered);
        $store = new InMemoryPartnerStore;
        $customerId = $store->addPartner(
            $organizationId,
            'Client de recette',
            billingAddress: new AddressSummary('1 rue de test', null, 'Douala', null, null, 'CM'),
        );
        $order = new OrderData(
            $order->id,
            $order->organizationId,
            $order->number,
            $customerId,
            $order->quoteId,
            $order->status,
            $order->billingStatus,
            $order->currency,
            $order->totalExclTax,
            $order->totalTax,
            $order->totalInclTax,
            $order->lines,
            $order->deliveredQuantities,
        );
        $statusUpdater = new FakeOrderStatusUpdater;
        $this->app->instance(OrderQuery::class, new FakeOrderQuery($order));
        $this->app->instance(OrderStatusUpdater::class, $statusUpdater);
        $this->app->instance(CustomerQuery::class, new InMemoryCustomerQuery($store));
        Event::fake([InvoiceIssued::class]);

        $service = $this->app->make(InvoiceIssuer::class);
        $first = $service->issueFromDeliveredOrder($organizationId, $order->id, 'corr-1');
        $second = $service->issueFromDeliveredOrder($organizationId, $order->id, 'corr-2');

        self::assertSame($first->id, $second->id);
        self::assertSame('Client de recette', $first->customerName);
        self::assertSame('1 rue de test', $first->billingAddress['line1']);
        self::assertSame('FAC-CMD-001', $first->number);
        self::assertSame('issued', $first->status);
        self::assertSame(BillingStatus::Invoiced, $statusUpdater->lastStatus);
        self::assertDatabaseCount('billing_invoices', 1);
        Event::assertDispatchedTimes(InvoiceIssued::class, 1);
        Event::assertDispatched(InvoiceIssued::class, static fn (InvoiceIssued $event): bool => $event->invoiceId === $first->id);
    }

    public function test_order_must_be_fully_delivered_before_invoice_creation(): void
    {
        $order = $this->order((string) Str::uuid7(), OrderStatus::PartiallyDelivered);
        $this->app->instance(OrderQuery::class, new FakeOrderQuery($order));

        $this->expectException(SalesException::class);
        $this->expectExceptionMessage('Seule une commande entièrement livrée peut être facturée.');
        $this->app->make(InvoiceIssuer::class)->issueFromDeliveredOrder($order->organizationId, $order->id, 'corr-1');
    }

    public function test_cancelled_order_cannot_be_invoiced(): void
    {
        $order = $this->order((string) Str::uuid7(), OrderStatus::Cancelled);
        $this->app->instance(OrderQuery::class, new FakeOrderQuery($order));

        try {
            $this->app->make(InvoiceIssuer::class)->issueFromDeliveredOrder($order->organizationId, $order->id, 'corr-1');
            self::fail('Une commande annulée ne doit pas être facturable.');
        } catch (SalesException $exception) {
            self::assertSame('sales.conflict', $exception->errorCode);
        }

        self::assertDatabaseCount('billing_invoices', 0);
    }

    public function test_order_customer_must_belong_to_the_same_organization(): void
    {
        $order = $this->order((string) Str::uuid7(), OrderStatus::Delivered);
        $this->app->instance(OrderQuery::class, new FakeOrderQuery($order));
        $this->app->instance(CustomerQuery::class, new InMemoryCustomerQuery(new InMemoryPartnerStore));

        $this->expectException(PartnerNotFound::class);
        $this->app->make(InvoiceIssuer::class)->issueFromDeliveredOrder($order->organizationId, $order->id, 'corr-1');
    }

    private function order(string $organizationId, OrderStatus $status): OrderData
    {
        $customerId = (string) Str::uuid7();

        return new OrderData(
            id: (string) Str::uuid7(),
            organizationId: $organizationId,
            number: 'CMD-001',
            customerId: $customerId,
            quoteId: null,
            status: $status,
            billingStatus: BillingStatus::NotInvoiced,
            currency: 'XAF',
            totalExclTax: '1000.00',
            totalTax: '100.00',
            totalInclTax: '1100.00',
            lines: [new LineData('line-1', 'product-1', 'REF-1', 'Article test', 'stockable', 'U', '1', '1000.00', '0', '10.000', '1000.00', '100.00', '1100.00')],
            deliveredQuantities: ['line-1' => '1'],
        );
    }
}

final class FakeOrderQuery implements OrderQuery
{
    public function __construct(private readonly OrderData $order) {}

    public function find(string $organizationId, string $id): OrderData
    {
        if ($organizationId !== $this->order->organizationId || $id !== $this->order->id) {
            throw SalesException::notFound();
        }

        return $this->order;
    }
}

final class FakeOrderStatusUpdater implements OrderStatusUpdater
{
    public ?BillingStatus $lastStatus = null;

    public function updateBillingStatus(string $organizationId, string $orderId, BillingStatus $status): void
    {
        $this->lastStatus = $status;
    }
}
