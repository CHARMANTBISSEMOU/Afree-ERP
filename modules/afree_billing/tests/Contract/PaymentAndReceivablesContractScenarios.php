<?php

declare(strict_types=1);

namespace Afree\Billing\Tests\Contract;

use Afree\Billing\Contracts\Services\PaymentQuery;
use Afree\Billing\Contracts\Services\ReceivablesQuery;

/**
 * Scénarios partagés exécutés à l'identique sur l'implémentation Eloquent et les faux InMemory.
 */
trait PaymentAndReceivablesContractScenarios
{
    abstract protected function paymentQuery(): PaymentQuery;

    abstract protected function receivablesQuery(): ReceivablesQuery;

    /** @param list<array{invoice_id: string, invoice_number: string, amount: int}> $allocations */
    abstract protected function seedPayment(
        string $organizationId,
        string $paymentId,
        string $customerId,
        string $customerName,
        int $amount,
        string $currency,
        string $idempotencyKey,
        array $allocations,
    ): void;

    abstract protected function seedReceivable(
        string $organizationId,
        string $invoiceId,
        string $invoiceNumber,
        string $customerId,
        string $customerName,
        string $currency,
        string $status,
        int $totalAmount,
        int $paidAmount,
        string $dueDate,
    ): void;

    public function test_contract_queries_isolate_organizations_and_compute_totals(): void
    {
        $orgA = '11111111-1111-4111-8111-111111111111';
        $orgB = '22222222-2222-4222-8222-222222222222';
        $custA = '33333333-3333-4333-8333-333333333333';
        $inv1 = '44444444-4444-4444-8444-444444444441';
        $inv2 = '44444444-4444-4444-8444-444444444442';
        $pay1 = '55555555-5555-4555-8555-555555555551';

        $this->seedReceivable($orgA, $inv1, 'FAC-001', $custA, 'Client Contract', 'XAF', 'partially_paid', 50000, 20000, '2026-12-01');
        $this->seedReceivable($orgA, $inv2, 'FAC-002', $custA, 'Client Contract', 'XAF', 'issued', 15000, 0, '2026-12-20');

        $this->seedPayment($orgA, $pay1, $custA, 'Client Contract', 25000, 'XAF', 'contract-key-1', [
            ['invoice_id' => $inv1, 'invoice_number' => 'FAC-001', 'amount' => 20000],
        ]);

        $payments = $this->paymentQuery();
        $receivables = $this->receivablesQuery();

        // Lectures de base et isolation par organisation
        self::assertNotNull($payments->findById($orgA, $pay1));
        self::assertNull($payments->findById($orgB, $pay1));
        self::assertNotNull($payments->findByIdempotencyKey($orgA, 'contract-key-1'));
        self::assertNull($payments->findByIdempotencyKey($orgB, 'contract-key-1'));
        self::assertSame(20000, $payments->totalPaidForInvoice($orgA, $inv1));
        self::assertSame(0, $payments->totalPaidForInvoice($orgB, $inv1));
        self::assertCount(1, $payments->listForInvoice($orgA, $inv1));
        self::assertCount(1, $payments->listForCustomer($orgA, $custA));

        // Impayés et totaux client
        $open = $receivables->listOpenReceivables($orgA, $custA, '2026-12-13');
        self::assertCount(2, $open);
        $overdue = $receivables->listOverdue($orgA, '2026-12-13');
        self::assertCount(1, $overdue);
        self::assertSame('FAC-001', $overdue[0]->invoiceNumber);
        self::assertSame(12, $overdue[0]->daysOverdue);

        $totals = $receivables->customerTotals($orgA, $custA, 'XAF', '2026-12-13');
        self::assertSame(2, $totals->openInvoicesCount);
        self::assertSame(1, $totals->overdueInvoicesCount);
        self::assertSame(65000, $totals->totalBilledAmount);
        self::assertSame(20000, $totals->totalPaidAmount);
        self::assertSame(45000, $totals->totalOutstandingAmount);
        self::assertSame(30000, $totals->totalOverdueAmount);
        self::assertSame(5000, $totals->unallocatedCreditAmount);
        self::assertSame(45000, $receivables->organizationOutstandingTotal($orgA, 'XAF'));
        self::assertSame(0, $receivables->organizationOutstandingTotal($orgB, 'XAF'));
    }
}
