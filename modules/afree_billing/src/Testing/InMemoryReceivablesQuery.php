<?php

declare(strict_types=1);

namespace Afree\Billing\Testing;

use Afree\Billing\Contracts\Dto\CustomerReceivablesTotals;
use Afree\Billing\Contracts\Dto\ReceivableSummary;
use Afree\Billing\Contracts\Services\ReceivablesQuery;
use DateTimeImmutable;

final class InMemoryReceivablesQuery implements ReceivablesQuery
{
    public function __construct(private readonly InMemoryBillingStore $store) {}

    /** @return list<ReceivableSummary> */
    public function listOpenReceivables(
        string $organizationId,
        ?string $customerId = null,
        ?string $asOfDate = null,
        int $limit = 100,
    ): array {
        $refDate = $this->referenceDate($asOfDate);
        $items = [];

        foreach ($this->store->receivablesForOrganization($organizationId) as $row) {
            if (! in_array($row->status, ['issued', 'partially_paid'], true) || $row->balanceAmount <= 0) {
                continue;
            }
            if ($customerId !== null && $row->customerId !== $customerId) {
                continue;
            }
            $items[] = $this->withOverdueAsOf($row, $refDate);
        }

        usort($items, static fn (ReceivableSummary $a, ReceivableSummary $b): int => [
            $a->dueDate ?? '9999-12-31',
            $a->invoiceNumber,
        ] <=> [
            $b->dueDate ?? '9999-12-31',
            $b->invoiceNumber,
        ]);

        return array_slice($items, 0, max(1, $limit));
    }

    /** @return list<ReceivableSummary> */
    public function listOverdue(
        string $organizationId,
        ?string $asOfDate = null,
        int $limit = 100,
    ): array {
        $overdue = array_values(array_filter(
            $this->listOpenReceivables($organizationId, null, $asOfDate, 1000),
            static fn (ReceivableSummary $r): bool => $r->isOverdue,
        ));

        return array_slice($overdue, 0, max(1, $limit));
    }

    public function customerTotals(
        string $organizationId,
        string $customerId,
        string $currency = 'XAF',
        ?string $asOfDate = null,
    ): CustomerReceivablesTotals {
        $currency = strtoupper($currency);
        $refDate = $this->referenceDate($asOfDate);
        $openCount = 0;
        $overdueCount = 0;
        $billed = 0;
        $paid = 0;
        $outstanding = 0;
        $overdueAmount = 0;

        foreach ($this->store->receivablesForOrganization($organizationId) as $row) {
            if ($row->customerId !== $customerId || strtoupper($row->currency) !== $currency) {
                continue;
            }
            if (in_array($row->status, ['draft', 'cancelled'], true)) {
                continue;
            }
            $evaluated = $this->withOverdueAsOf($row, $refDate);
            $billed += $evaluated->totalAmount;
            $paid += $evaluated->paidAmount;
            if ($evaluated->balanceAmount > 0 && in_array($evaluated->status, ['issued', 'partially_paid'], true)) {
                $openCount++;
                $outstanding += $evaluated->balanceAmount;
                if ($evaluated->isOverdue) {
                    $overdueCount++;
                    $overdueAmount += $evaluated->balanceAmount;
                }
            }
        }

        $unallocatedCredit = 0;
        foreach ($this->store->paymentsForOrganization($organizationId) as $payment) {
            if ($payment->customerId === $customerId && strtoupper($payment->currency) === $currency) {
                $unallocatedCredit += $payment->unallocatedAmount;
            }
        }

        return new CustomerReceivablesTotals(
            customerId: $customerId,
            currency: $currency,
            openInvoicesCount: $openCount,
            overdueInvoicesCount: $overdueCount,
            totalBilledAmount: $billed,
            totalPaidAmount: $paid,
            totalOutstandingAmount: $outstanding,
            totalOverdueAmount: $overdueAmount,
            unallocatedCreditAmount: $unallocatedCredit,
        );
    }

    public function organizationOutstandingTotal(string $organizationId, string $currency = 'XAF'): int
    {
        $currency = strtoupper($currency);
        $total = 0;
        foreach ($this->listOpenReceivables($organizationId, null, null, 10000) as $row) {
            if (strtoupper($row->currency) === $currency) {
                $total += $row->balanceAmount;
            }
        }

        return $total;
    }

    private function referenceDate(?string $asOfDate): DateTimeImmutable
    {
        return new DateTimeImmutable(($asOfDate ?? now()->toDateString()).' 00:00:00');
    }

    private function withOverdueAsOf(ReceivableSummary $row, DateTimeImmutable $refDate): ReceivableSummary
    {
        $isOverdue = false;
        $daysOverdue = 0;

        if ($row->dueDate !== null && $row->balanceAmount > 0) {
            $due = new DateTimeImmutable($row->dueDate.' 00:00:00');
            if ($due < $refDate) {
                $isOverdue = true;
                $daysOverdue = (int) $due->diff($refDate)->days;
            }
        }

        return new ReceivableSummary(
            invoiceId: $row->invoiceId,
            organizationId: $row->organizationId,
            invoiceNumber: $row->invoiceNumber,
            customerId: $row->customerId,
            customerName: $row->customerName,
            customerReference: $row->customerReference,
            currency: $row->currency,
            status: $row->status,
            totalAmount: $row->totalAmount,
            paidAmount: $row->paidAmount,
            balanceAmount: $row->balanceAmount,
            issuedAt: $row->issuedAt,
            dueDate: $row->dueDate,
            isOverdue: $isOverdue,
            daysOverdue: $daysOverdue,
        );
    }
}
