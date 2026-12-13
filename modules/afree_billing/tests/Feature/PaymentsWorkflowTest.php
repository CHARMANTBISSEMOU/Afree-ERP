<?php

declare(strict_types=1);

namespace Afree\Billing\Tests\Feature;

use Afree\Billing\Application\Payment\AllocatePayment;
use Afree\Billing\Application\Payment\RecordPayment;
use Afree\Billing\Application\Payment\RecordPaymentInput;
use Afree\Billing\Contracts\Exceptions\CurrencyMismatchException;
use Afree\Billing\Contracts\Exceptions\CustomerMismatchException;
use Afree\Billing\Contracts\Exceptions\DuplicatePaymentException;
use Afree\Billing\Contracts\Exceptions\InvalidPaymentException;
use Afree\Billing\Contracts\Exceptions\InvoiceNotPayableException;
use Afree\Billing\Contracts\Exceptions\OverpaymentException;
use Afree\Billing\Tests\Support\BillingTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class PaymentsWorkflowTest extends TestCase
{
    use BillingTestHelpers;
    use RefreshDatabase;

    public function test_partial_payment_then_settlement_and_idempotent_replay_and_overpayment_blocking(): void
    {
        $org = $this->organization();
        $customerId = $this->createCustomer($org, 'École Les Flamboyants');
        $invoice = $this->createInvoice($org, $customerId, [
            'invoice_number' => 'FAC-2026-0001',
            'total_amount' => 50000,
            'balance_amount' => 50000,
            'currency' => 'XAF',
        ]);

        $recordPayment = app(RecordPayment::class);

        // 1. Premier paiement partiel : 20 000 FCFA -> solde 30 000 FCFA, statut partially_paid
        $first = $recordPayment->handle(new RecordPaymentInput(
            organizationId: $org,
            customerId: $customerId,
            paymentDate: '2026-12-13',
            methodCode: 'cash',
            amount: 20000,
            currency: 'XAF',
            reference: null,
            idempotencyKey: 'pay-50000-part-1',
            allocations: [
                ['invoice_id' => (string) $invoice->id, 'amount' => 20000],
            ],
        ));

        self::assertFalse($first->replayed);
        self::assertSame(20000, $first->payment->allocatedAmount);
        self::assertSame(0, $first->payment->unallocatedAmount);
        self::assertSame([], $first->paidInvoiceIds);

        $invoice->refresh();
        self::assertSame(20000, $invoice->paid_amount);
        self::assertSame(30000, $invoice->balance_amount);
        self::assertSame('partially_paid', $invoice->status);
        self::assertNull($invoice->paid_at);

        // 2. Rejeu du premier règlement avec la même clé : aucune double imputation
        $replay = $recordPayment->handle(new RecordPaymentInput(
            organizationId: $org,
            customerId: $customerId,
            paymentDate: '2026-12-13',
            methodCode: 'cash',
            amount: 20000,
            currency: 'XAF',
            reference: null,
            idempotencyKey: 'pay-50000-part-1',
            allocations: [
                ['invoice_id' => (string) $invoice->id, 'amount' => 20000],
            ],
        ));

        self::assertTrue($replay->replayed);
        self::assertSame($first->payment->id, $replay->payment->id);
        $invoice->refresh();
        self::assertSame(20000, $invoice->paid_amount);
        self::assertSame(30000, $invoice->balance_amount);
        self::assertDatabaseCount('billing_payments', 1);
        self::assertDatabaseCount('billing_payment_allocations', 1);

        // 3. Rejet d'un dépassement sur le solde restant (35 000 > 30 000)
        try {
            $recordPayment->handle(new RecordPaymentInput(
                organizationId: $org,
                customerId: $customerId,
                paymentDate: '2026-12-13',
                methodCode: 'mobile_money',
                amount: 35000,
                currency: 'XAF',
                reference: 'MM-9991',
                idempotencyKey: 'pay-over-limit',
                allocations: [
                    ['invoice_id' => (string) $invoice->id, 'amount' => 35000],
                ],
            ));
            self::fail('Expected OverpaymentException');
        } catch (OverpaymentException $e) {
            self::assertSame('billing.payment.overpayment', $e->errorCode());
        }

        // L'erreur ne doit pas avoir mémorisé la clé d'idempotence ni modifié la facture
        self::assertDatabaseCount('billing_payments', 1);
        $invoice->refresh();
        self::assertSame(30000, $invoice->balance_amount);

        // 4. Second paiement de 30 000 FCFA -> solde 0, statut paid
        $second = $recordPayment->handle(new RecordPaymentInput(
            organizationId: $org,
            customerId: $customerId,
            paymentDate: '2026-12-13',
            methodCode: 'bank_transfer',
            amount: 30000,
            currency: 'XAF',
            reference: 'VIR-2026-88',
            idempotencyKey: 'pay-50000-part-2',
            allocations: [
                ['invoice_id' => (string) $invoice->id, 'amount' => 30000],
            ],
        ));

        self::assertFalse($second->replayed);
        self::assertSame([(string) $invoice->id], $second->paidInvoiceIds);

        $invoice->refresh();
        self::assertSame(50000, $invoice->paid_amount);
        self::assertSame(0, $invoice->balance_amount);
        self::assertSame('paid', $invoice->status);
        self::assertNotNull($invoice->paid_at);
    }

    public function test_splits_one_payment_across_multiple_invoices_and_tracks_unallocated_remainder(): void
    {
        $org = $this->organization();
        $customerId = $this->createCustomer($org);
        $inv1 = $this->createInvoice($org, $customerId, ['invoice_number' => 'FAC-01', 'total_amount' => 15000, 'balance_amount' => 15000]);
        $inv2 = $this->createInvoice($org, $customerId, ['invoice_number' => 'FAC-02', 'total_amount' => 25000, 'balance_amount' => 25000]);
        $inv3 = $this->createInvoice($org, $customerId, ['invoice_number' => 'FAC-03', 'total_amount' => 20000, 'balance_amount' => 20000]);

        $recordPayment = app(RecordPayment::class);
        $allocatePayment = app(AllocatePayment::class);

        // Paiement de 45 000 FCFA : solde FAC-01 (15 000), paie partiellement FAC-02 (20 000), reste 10 000 à affecter
        $result = $recordPayment->handle(new RecordPaymentInput(
            organizationId: $org,
            customerId: $customerId,
            paymentDate: '2026-12-13',
            methodCode: 'check',
            amount: 45000,
            currency: 'XAF',
            reference: 'CHQ-7712',
            idempotencyKey: 'pay-multi-1',
            allocations: [
                ['invoice_id' => (string) $inv1->id, 'amount' => 15000],
                ['invoice_id' => (string) $inv2->id, 'amount' => 20000],
            ],
        ));

        self::assertSame(35000, $result->payment->allocatedAmount);
        self::assertSame(10000, $result->payment->unallocatedAmount);
        self::assertSame([(string) $inv1->id], $result->paidInvoiceIds);

        // Tenter d'affecter 12 000 alors qu'il ne reste que 10 000 -> bloqué
        try {
            $allocatePayment->handle($org, $result->payment->id, [
                ['invoice_id' => (string) $inv3->id, 'amount' => 12000],
            ]);
            self::fail('Expected OverpaymentException');
        } catch (OverpaymentException) {
            // attendu
        }

        // Tenter d'affecter en double sur FAC-02 déjà présente sur ce paiement -> bloqué
        try {
            $allocatePayment->handle($org, $result->payment->id, [
                ['invoice_id' => (string) $inv2->id, 'amount' => 5000],
            ]);
            self::fail('Expected DuplicatePaymentException');
        } catch (DuplicatePaymentException) {
            // attendu
        }

        // Affecter les 10 000 restants sur FAC-03 -> paiement entièrement soldé
        $updated = $allocatePayment->handle($org, $result->payment->id, [
            ['invoice_id' => (string) $inv3->id, 'amount' => 10000],
        ]);

        self::assertSame(45000, $updated->allocatedAmount);
        self::assertSame(0, $updated->unallocatedAmount);
        self::assertSame(10000, $inv3->fresh()->balance_amount);
        self::assertSame('partially_paid', $inv3->fresh()->status);
    }

    public function test_blocks_non_payable_invoices_currency_mismatch_customer_mismatch_and_cross_org(): void
    {
        $orgA = $this->organization();
        $orgB = $this->organization();
        $custA1 = $this->createCustomer($orgA, 'Client A1');
        $custA2 = $this->createCustomer($orgA, 'Client A2');
        $custB = $this->createCustomer($orgB, 'Client B');

        $draftInv = $this->createInvoice($orgA, $custA1, ['status' => 'draft', 'total_amount' => 10000, 'balance_amount' => 10000]);
        $cancelledInv = $this->createInvoice($orgA, $custA1, ['status' => 'cancelled', 'total_amount' => 10000, 'balance_amount' => 0]);
        $eurInv = $this->createInvoice($orgA, $custA1, ['currency' => 'EUR', 'total_amount' => 10000, 'balance_amount' => 10000]);
        $otherCustInv = $this->createInvoice($orgA, $custA2, ['total_amount' => 10000, 'balance_amount' => 10000]);
        $otherOrgInv = $this->createInvoice($orgB, $custB, ['total_amount' => 10000, 'balance_amount' => 10000]);

        $record = app(RecordPayment::class);

        $this->assertThrowsBilling(InvoiceNotPayableException::class, fn () => $record->handle(
            new RecordPaymentInput($orgA, $custA1, '2026-12-13', 'cash', 5000, 'XAF', null, 'k-draft', allocations: [['invoice_id' => (string) $draftInv->id, 'amount' => 5000]]),
        ));

        $this->assertThrowsBilling(InvoiceNotPayableException::class, fn () => $record->handle(
            new RecordPaymentInput($orgA, $custA1, '2026-12-13', 'cash', 5000, 'XAF', null, 'k-cancel', allocations: [['invoice_id' => (string) $cancelledInv->id, 'amount' => 5000]]),
        ));

        $this->assertThrowsBilling(CurrencyMismatchException::class, fn () => $record->handle(
            new RecordPaymentInput($orgA, $custA1, '2026-12-13', 'cash', 5000, 'XAF', null, 'k-eur', allocations: [['invoice_id' => (string) $eurInv->id, 'amount' => 5000]]),
        ));

        $this->assertThrowsBilling(CustomerMismatchException::class, fn () => $record->handle(
            new RecordPaymentInput($orgA, $custA1, '2026-12-13', 'cash', 5000, 'XAF', null, 'k-cust', allocations: [['invoice_id' => (string) $otherCustInv->id, 'amount' => 5000]]),
        ));

        $this->assertThrowsBilling(InvalidPaymentException::class, fn () => $record->handle(
            new RecordPaymentInput($orgA, $custA1, '2026-12-13', 'cash', 5000, 'XAF', null, 'k-org', allocations: [['invoice_id' => (string) $otherOrgInv->id, 'amount' => 5000]]),
        ));

        $this->assertThrowsBilling(InvalidPaymentException::class, fn () => $record->handle(
            new RecordPaymentInput($orgA, $custA1, '2026-12-13', 'bank_transfer', 5000, 'XAF', null, 'k-noref'),
        ));
    }

    /** @param class-string<\Throwable> $exceptionClass */
    private function assertThrowsBilling(string $exceptionClass, callable $fn): void
    {
        try {
            $fn();
            self::fail('Expected '.$exceptionClass);
        } catch (\Throwable $e) {
            self::assertInstanceOf($exceptionClass, $e);
        }
    }
}
