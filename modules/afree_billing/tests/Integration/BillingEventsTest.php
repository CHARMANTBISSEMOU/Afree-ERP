<?php

declare(strict_types=1);

namespace Afree\Billing\Tests\Integration;

use Afree\Billing\Application\Payment\DetectOverdueInvoicesService;
use Afree\Billing\Application\Payment\RecordPayment;
use Afree\Billing\Contracts\Events\InvoiceOverdue;
use Afree\Billing\Contracts\Events\InvoicePaid;
use Afree\Billing\Contracts\Events\PaymentReceived;
use Afree\Billing\Infrastructure\Models\BillingCreditNote;
use Afree\Billing\Tests\Support\BillingTestHelpers;
use Afree\Sales\Contracts\Dto\BillingStatus;
use Afree\Sales\Contracts\Services\OrderStatusUpdater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

final class BillingEventsTest extends TestCase
{
    use BillingTestHelpers;
    use RefreshDatabase;

    public function test_dispatches_payment_received_and_invoice_paid_after_commit_without_duplicates(): void
    {
        $org = $this->organization();
        $customerId = $this->createCustomer($org, 'Client Événements');
        $invoice = $this->createInvoice($org, $customerId, [
            'number' => 'FAC-EVT-01',
            'total_amount' => 50000,
        ]);

        /** @var list<object> $dispatched */
        $dispatched = [];
        Event::listen(PaymentReceived::class, static function (PaymentReceived $event) use (&$dispatched): void {
            $dispatched[] = $event;
        });
        Event::listen(InvoicePaid::class, static function (InvoicePaid $event) use (&$dispatched): void {
            $dispatched[] = $event;
        });

        $recordPayment = app(RecordPayment::class);

        $recordPayment->handle(
            organizationId: $org,
            customerId: $customerId,
            paymentDate: '2026-12-13',
            methodCode: 'cash',
            amount: 20000,
            currency: 'XAF',
            reference: null,
            idempotencyKey: 'evt-part-1',
            correlationId: 'corr-1',
            allocations: [['invoice_id' => (string) $invoice->id, 'amount' => 20000]],
        );

        self::assertCount(1, $dispatched);
        self::assertInstanceOf(PaymentReceived::class, $dispatched[0]);
        $payload = $dispatched[0]->toArray();
        self::assertSame('billing.payment.received', $payload['event']);
        self::assertSame(1, $payload['version']);
        self::assertSame(20000, $payload['amount']);
        self::assertSame('XAF', $payload['currency']);

        // Rejeu -> aucun nouvel événement
        $recordPayment->handle(
            organizationId: $org,
            customerId: $customerId,
            paymentDate: '2026-12-13',
            methodCode: 'cash',
            amount: 20000,
            currency: 'XAF',
            reference: null,
            idempotencyKey: 'evt-part-1',
            allocations: [['invoice_id' => (string) $invoice->id, 'amount' => 20000]],
        );
        self::assertCount(1, $dispatched);

        // Solde final -> PaymentReceived + InvoicePaid
        $recordPayment->handle(
            organizationId: $org,
            customerId: $customerId,
            paymentDate: '2026-12-13',
            methodCode: 'bank_transfer',
            amount: 30000,
            currency: 'XAF',
            reference: 'VIR-EVT-02',
            idempotencyKey: 'evt-part-2',
            correlationId: 'corr-2',
            allocations: [['invoice_id' => (string) $invoice->id, 'amount' => 30000]],
        );

        self::assertCount(3, $dispatched);
        self::assertInstanceOf(PaymentReceived::class, $dispatched[1]);
        self::assertInstanceOf(InvoicePaid::class, $dispatched[2]);
        self::assertSame('billing.invoice.paid', $dispatched[2]->toArray()['event']);
        self::assertSame(50000, $dispatched[2]->paidAmount);
    }

    public function test_events_are_not_dispatched_when_transaction_rolls_back(): void
    {
        $org = $this->organization();
        $customerId = $this->createCustomer($org);
        $invoice = $this->createInvoice($org, $customerId, ['total_amount' => 10000]);

        $count = 0;
        Event::listen(PaymentReceived::class, static function () use (&$count): void {
            $count++;
        });

        try {
            DB::transaction(function () use ($org, $customerId, $invoice): void {
                app(RecordPayment::class)->handle(
                    organizationId: $org,
                    customerId: $customerId,
                    paymentDate: '2026-12-13',
                    methodCode: 'cash',
                    amount: 10000,
                    currency: 'XAF',
                    reference: null,
                    idempotencyKey: 'evt-rollback',
                    allocations: [['invoice_id' => (string) $invoice->id, 'amount' => 10000]],
                );
                throw new \RuntimeException('Annulation simulée');
            });
        } catch (\RuntimeException) {
            // attendu
        }

        self::assertSame(0, $count);
        self::assertDatabaseCount('billing_payments', 0);
    }

    public function test_overdue_event_is_dispatched_once_and_payment_migration_is_reversible(): void
    {
        $org = $this->organization();
        $customerId = $this->createCustomer($org, 'Client Retard');
        $this->createInvoice($org, $customerId, [
            'number' => 'FAC-LATE-01',
            'total_amount' => 30000,
            'due_date' => '2026-12-01',
        ]);

        $events = [];
        Event::listen(InvoiceOverdue::class, static function (InvoiceOverdue $event) use (&$events): void {
            $events[] = $event;
        });

        $service = app(DetectOverdueInvoicesService::class);
        self::assertCount(1, $service->handle($org, '2026-12-13'));
        self::assertCount(0, $service->handle($org, '2026-12-14'));
        self::assertCount(1, $events);
        self::assertSame('billing.invoice.overdue', $events[0]->name());
        self::assertSame(30000, $events[0]->balanceAmount);
        self::assertSame('30000', $events[0]->balance);
        self::assertSame(12, $events[0]->daysOverdue);

        // Exercise this specific migration; other modules may add migrations later.
        $migration = require base_path('modules/afree_billing/migrations/2026_12_18_000100_create_billing_payment_tables.php');
        $migration->down();
        self::assertFalse(Schema::hasTable('billing_payments'));
        $migration->up();
        self::assertTrue(Schema::hasTable('billing_payments'));
    }

    public function test_settled_with_credit_note_dispatches_invoice_paid_and_notifies_sales_order(): void
    {
        $org = $this->organization();
        $customerId = $this->createCustomer($org, 'Client Avoir Mixte');
        $orderId = (string) Str::uuid7();
        $invoice = $this->createInvoice($org, $customerId, [
            'number' => 'FAC-SETTLE-01',
            'order_id' => $orderId,
            'total_amount' => 40000,
            'status' => 'partially_credited',
        ]);

        BillingCreditNote::query()->create([
            'id' => (string) Str::uuid7(),
            'organization_id' => $org,
            'invoice_id' => (string) $invoice->id,
            'number' => 'AV-2026-0001',
            'status' => 'issued',
            'reason' => 'Remise commerciale',
            'currency' => 'XAF',
            'amount' => 15000,
            'idempotency_key' => 'cn-settle-1',
            'issued_at' => now(),
        ]);

        $capturedOrderUpdates = [];
        $this->app->instance(OrderStatusUpdater::class, new class($capturedOrderUpdates) implements OrderStatusUpdater
        {
            /** @var array<int, array{org: string, order: string, status: BillingStatus}> */
            private array $updates;

            public function __construct(array &$updates)
            {
                $this->updates = &$updates;
            }

            public function updateBillingStatus(string $organizationId, string $orderId, BillingStatus $status): void
            {
                $this->updates[] = ['org' => $organizationId, 'order' => $orderId, 'status' => $status];
            }
        });

        $paidEvents = [];
        Event::listen(InvoicePaid::class, static function (InvoicePaid $event) use (&$paidEvents): void {
            $paidEvents[] = $event;
        });

        $result = app(RecordPayment::class)->handle(
            organizationId: $org,
            customerId: $customerId,
            paymentDate: '2026-12-15',
            methodCode: 'bank_transfer',
            amount: 25000,
            currency: 'XAF',
            reference: 'VIR-SETTLE-1',
            idempotencyKey: 'pay-settle-1',
            allocations: [['invoice_id' => (string) $invoice->id, 'amount' => 25000]],
        );

        self::assertSame('settled', $invoice->fresh()->status);
        self::assertSame([(string) $invoice->id], $result['paid_invoice_ids']);
        self::assertCount(1, $paidEvents);
        self::assertSame(25000, $paidEvents[0]->paidAmount);
        self::assertCount(1, $capturedOrderUpdates);
        self::assertSame($orderId, $capturedOrderUpdates[0]['order']);
        self::assertSame(BillingStatus::Paid, $capturedOrderUpdates[0]['status']);
    }
}
