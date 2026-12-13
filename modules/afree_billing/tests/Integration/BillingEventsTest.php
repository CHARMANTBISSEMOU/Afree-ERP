<?php

declare(strict_types=1);

namespace Afree\Billing\Tests\Integration;

use Afree\Billing\Application\Payment\DetectOverdueInvoicesService;
use Afree\Billing\Application\Payment\RecordPayment;
use Afree\Billing\Application\Payment\RecordPaymentInput;
use Afree\Billing\Contracts\Events\InvoiceOverdue;
use Afree\Billing\Contracts\Events\InvoicePaid;
use Afree\Billing\Contracts\Events\PaymentReceived;
use Afree\Billing\Tests\Support\BillingTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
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
            'invoice_number' => 'FAC-EVT-01',
            'total_amount' => 50000,
            'balance_amount' => 50000,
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

        // Paiement partiel -> PaymentReceived seul (pas InvoicePaid)
        $recordPayment->handle(new RecordPaymentInput(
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
        ));

        self::assertCount(1, $dispatched);
        self::assertInstanceOf(PaymentReceived::class, $dispatched[0]);
        $payload = $dispatched[0]->toArray();
        self::assertSame('billing.payment.received', $payload['event']);
        self::assertSame(1, $payload['version']);
        self::assertSame(20000, $payload['amount']);
        self::assertSame('XAF', $payload['currency']);

        // Rejeu -> aucun nouvel événement
        $recordPayment->handle(new RecordPaymentInput(
            organizationId: $org,
            customerId: $customerId,
            paymentDate: '2026-12-13',
            methodCode: 'cash',
            amount: 20000,
            currency: 'XAF',
            reference: null,
            idempotencyKey: 'evt-part-1',
            allocations: [['invoice_id' => (string) $invoice->id, 'amount' => 20000]],
        ));
        self::assertCount(1, $dispatched);

        // Solde final -> PaymentReceived + InvoicePaid
        $recordPayment->handle(new RecordPaymentInput(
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
        ));

        self::assertCount(3, $dispatched);
        self::assertInstanceOf(PaymentReceived::class, $dispatched[1]);
        self::assertInstanceOf(InvoicePaid::class, $dispatched[2]);
        self::assertSame('billing.invoice.paid', $dispatched[2]->toArray()['event']);
        self::assertSame(50000, $dispatched[2]->paidAmount);
    }

    public function test_events_are_not_dispatched_when_outer_transaction_rolls_back(): void
    {
        $org = $this->organization();
        $customerId = $this->createCustomer($org);
        $invoice = $this->createInvoice($org, $customerId, ['total_amount' => 10000, 'balance_amount' => 10000]);

        $count = 0;
        Event::listen(PaymentReceived::class, static function () use (&$count): void {
            $count++;
        });

        try {
            DB::transaction(function () use ($org, $customerId, $invoice): void {
                app(RecordPayment::class)->handle(new RecordPaymentInput(
                    organizationId: $org,
                    customerId: $customerId,
                    paymentDate: '2026-12-13',
                    methodCode: 'cash',
                    amount: 10000,
                    currency: 'XAF',
                    reference: null,
                    idempotencyKey: 'evt-rollback',
                    allocations: [['invoice_id' => (string) $invoice->id, 'amount' => 10000]],
                ));
                throw new \RuntimeException('Annulation simulée');
            });
        } catch (\RuntimeException) {
            // attendu
        }

        self::assertSame(0, $count);
        self::assertDatabaseCount('billing_payments', 0);
    }

    public function test_overdue_event_is_dispatched_once_per_invoice(): void
    {
        $org = $this->organization();
        $customerId = $this->createCustomer($org, 'Client Retard');
        $this->createInvoice($org, $customerId, [
            'invoice_number' => 'FAC-LATE-01',
            'total_amount' => 30000,
            'balance_amount' => 30000,
            'due_date' => '2026-12-01',
        ]);

        $events = [];
        Event::listen(InvoiceOverdue::class, static function (InvoiceOverdue $event) use (&$events): void {
            $events[] = $event;
        });

        $service = app(DetectOverdueInvoicesService::class);
        $first = $service->handle($org, '2026-12-13');
        $second = $service->handle($org, '2026-12-14');

        self::assertCount(1, $first);
        self::assertCount(0, $second);
        self::assertCount(1, $events);
        self::assertSame('billing.invoice.overdue', $events[0]->name());
        self::assertSame(30000, $events[0]->balanceAmount);
        self::assertSame('30000', $events[0]->balance);
        self::assertSame(12, $events[0]->daysOverdue);
    }
}
