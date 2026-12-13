<?php

declare(strict_types=1);

namespace Afree\Billing\Tests\Contract;

use Afree\Billing\Contracts\Dto\PaymentAllocationSummary;
use Afree\Billing\Contracts\Dto\PaymentSummary;
use Afree\Billing\Contracts\Dto\ReceivableSummary;
use Afree\Billing\Contracts\Services\PaymentQuery;
use Afree\Billing\Contracts\Services\ReceivablesQuery;
use Afree\Billing\Testing\InMemoryBillingStore;
use Afree\Billing\Testing\InMemoryPaymentQuery;
use Afree\Billing\Testing\InMemoryReceivablesQuery;
use PHPUnit\Framework\TestCase;

final class FakeBillingContractTest extends TestCase
{
    use PaymentAndReceivablesContractScenarios;

    private InMemoryBillingStore $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->store = new InMemoryBillingStore;
    }

    protected function paymentQuery(): PaymentQuery
    {
        return new InMemoryPaymentQuery($this->store);
    }

    protected function receivablesQuery(): ReceivablesQuery
    {
        return new InMemoryReceivablesQuery($this->store);
    }

    protected function seedPayment(
        string $organizationId,
        string $paymentId,
        string $customerId,
        string $customerName,
        int $amount,
        string $currency,
        string $idempotencyKey,
        array $allocations,
    ): void {
        $allocated = array_sum(array_column($allocations, 'amount'));
        $summaries = [];
        foreach ($allocations as $i => $alloc) {
            $summaries[] = new PaymentAllocationSummary(
                allocationId: 'alloc-'.$i,
                paymentId: $paymentId,
                invoiceId: $alloc['invoice_id'],
                invoiceNumber: $alloc['invoice_number'],
                amount: $alloc['amount'],
                allocatedAt: '2026-12-13T10:00:00.000000Z',
            );
        }

        $this->store->putPayment(new PaymentSummary(
            id: $paymentId,
            organizationId: $organizationId,
            customerId: $customerId,
            customerName: $customerName,
            customerReference: null,
            paymentDate: '2026-12-13',
            methodCode: 'cash',
            methodLabel: 'Espèces',
            amount: $amount,
            allocatedAmount: $allocated,
            unallocatedAmount: $amount - $allocated,
            currency: $currency,
            reference: null,
            idempotencyKey: $idempotencyKey,
            recordedAt: '2026-12-13T10:00:00.000000Z',
            allocations: $summaries,
        ));
    }

    protected function seedReceivable(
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
    ): void {
        $this->store->putReceivable(new ReceivableSummary(
            invoiceId: $invoiceId,
            organizationId: $organizationId,
            invoiceNumber: $invoiceNumber,
            customerId: $customerId,
            customerName: $customerName,
            customerReference: null,
            currency: $currency,
            status: $status,
            totalAmount: $totalAmount,
            paidAmount: $paidAmount,
            balanceAmount: max(0, $totalAmount - $paidAmount),
            issuedAt: '2026-12-01T00:00:00.000000Z',
            dueDate: $dueDate,
            isOverdue: false,
            daysOverdue: 0,
        ));
    }
}
