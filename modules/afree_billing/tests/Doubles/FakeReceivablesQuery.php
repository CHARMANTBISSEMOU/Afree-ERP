<?php

declare(strict_types=1);

namespace Afree\Billing\Tests\Doubles;

use Afree\Billing\Contracts\Dto\CustomerReceivablesTotals;
use Afree\Billing\Contracts\Dto\ReceivableSummary;
use Afree\Billing\Contracts\Services\ReceivablesQuery;
use Illuminate\Support\Carbon;

/** Implémentation en mémoire de ReceivablesQuery isolée par organisation (pour tests consommateurs). */
final class FakeReceivablesQuery implements ReceivablesQuery
{
    /** @var array<string, ReceivableSummary> */
    private array $receivables = [];

    /** @var array<string, int> */
    private array $unallocatedCredits = [];

    public function putReceivable(ReceivableSummary $receivable): void
    {
        $this->receivables[$receivable->invoiceId] = $receivable;
    }

    public function putUnallocatedCredit(string $organizationId, string $customerId, string $currency, int $amount): void
    {
        $this->unallocatedCredits[$organizationId.'|'.$customerId.'|'.strtoupper($currency)] = max(0, $amount);
    }

    /** @return list<ReceivableSummary> */
    public function listOpenReceivables(
        string $organizationId,
        ?string $customerId = null,
        ?string $asOfDate = null,
        int $limit = 100,
    ): array {
        $asOf = $asOfDate ?? now()->toDateString();
        $items = [];

        foreach ($this->receivables as $item) {
            if ($item->organizationId !== $organizationId || $item->balanceAmount <= 0) {
                continue;
            }
            if ($customerId !== null && $item->customerId !== $customerId) {
                continue;
            }
            $items[] = $this->recomputeOverdue($item, $asOf);
        }

        return array_slice($items, 0, max(1, $limit));
    }

    /** @return list<ReceivableSummary> */
    public function listOverdue(
        string $organizationId,
        ?string $asOfDate = null,
        int $limit = 100,
    ): array {
        $open = $this->listOpenReceivables($organizationId, null, $asOfDate, 1000);
        $overdue = array_values(array_filter(
            $open,
            static fn (ReceivableSummary $item): bool => $item->isOverdue,
        ));

        return array_slice($overdue, 0, max(1, $limit));
    }

    public function customerTotals(
        string $organizationId,
        string $customerId,
        string $currency = 'XAF',
        ?string $asOfDate = null,
    ): CustomerReceivablesTotals {
        $normCurrency = strtoupper($currency);
        $open = array_values(array_filter(
            $this->listOpenReceivables($organizationId, $customerId, $asOfDate, 1000),
            static fn (ReceivableSummary $r): bool => strtoupper($r->currency) === $normCurrency,
        ));

        $overdueCount = 0;
        $billed = 0;
        $paid = 0;
        $outstanding = 0;
        $overdueAmount = 0;

        foreach ($open as $item) {
            $billed += $item->totalAmount;
            $paid += $item->paidAmount;
            $outstanding += $item->balanceAmount;
            if ($item->isOverdue) {
                $overdueCount++;
                $overdueAmount += $item->balanceAmount;
            }
        }

        return new CustomerReceivablesTotals(
            customerId: $customerId,
            currency: $normCurrency,
            openInvoicesCount: count($open),
            overdueInvoicesCount: $overdueCount,
            totalBilledAmount: $billed,
            totalPaidAmount: $paid,
            totalOutstandingAmount: $outstanding,
            totalOverdueAmount: $overdueAmount,
            unallocatedCreditAmount: $this->unallocatedCredits[$organizationId.'|'.$customerId.'|'.$normCurrency] ?? 0,
        );
    }

    public function organizationOutstandingTotal(string $organizationId, string $currency = 'XAF'): int
    {
        $normCurrency = strtoupper($currency);
        $sum = 0;

        foreach ($this->listOpenReceivables($organizationId, null, null, 1000) as $item) {
            if (strtoupper($item->currency) === $normCurrency) {
                $sum += $item->balanceAmount;
            }
        }

        return $sum;
    }

    private function recomputeOverdue(ReceivableSummary $item, string $asOf): ReceivableSummary
    {
        $isOverdue = $item->dueDate !== null && $item->dueDate < $asOf && $item->balanceAmount > 0;
        $daysOverdue = $isOverdue
            ? (int) Carbon::parse($item->dueDate)->diffInDays(Carbon::parse($asOf))
            : 0;

        return new ReceivableSummary(
            invoiceId: $item->invoiceId,
            organizationId: $item->organizationId,
            invoiceNumber: $item->invoiceNumber,
            customerId: $item->customerId,
            customerName: $item->customerName,
            customerReference: $item->customerReference,
            currency: $item->currency,
            status: $item->status,
            totalAmount: $item->totalAmount,
            paidAmount: $item->paidAmount,
            balanceAmount: $item->balanceAmount,
            issueDate: $item->issueDate,
            dueDate: $item->dueDate,
            isOverdue: $isOverdue,
            daysOverdue: $daysOverdue,
        );
    }
}
