<?php

declare(strict_types=1);

namespace Afree\Billing\Infrastructure\Repositories;

use Afree\Billing\Contracts\Dto\CustomerReceivablesTotals;
use Afree\Billing\Contracts\Dto\ReceivableSummary;
use Afree\Billing\Contracts\Services\ReceivablesQuery;
use Afree\Billing\Infrastructure\Models\BillingInvoice;
use Afree\Billing\Infrastructure\Models\BillingPayment;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;

final class EloquentReceivablesQuery implements ReceivablesQuery
{
    /** @return list<ReceivableSummary> */
    public function listOpenReceivables(
        string $organizationId,
        ?string $customerId = null,
        ?string $asOfDate = null,
        int $limit = 100,
    ): array {
        $refDate = $this->referenceDate($asOfDate);

        $query = BillingInvoice::query()
            ->where('organization_id', $organizationId)
            ->whereIn('status', ['issued', 'partially_paid', 'partially_credited'])
            ->withSum('allocations', 'amount');

        if ($customerId !== null) {
            $query->where('customer_id', $customerId);
        }

        $rows = $query
            ->orderByRaw('CASE WHEN due_date IS NULL THEN 1 ELSE 0 END ASC')
            ->orderBy('due_date')
            ->orderBy('number')
            ->get();

        $open = [];
        foreach ($rows as $invoice) {
            $summary = $this->toSummary($invoice, $refDate);
            if ($summary->balanceAmount > 0) {
                $open[] = $summary;
            }
        }

        return array_slice($open, 0, max(1, $limit));
    }

    /** @return list<ReceivableSummary> */
    public function listOverdue(
        string $organizationId,
        ?string $asOfDate = null,
        int $limit = 100,
    ): array {
        $refDate = $this->referenceDate($asOfDate);
        $rows = $this->overdueInvoices($organizationId, $refDate)
            ->orderBy('due_date')
            ->orderBy('number')
            ->get();

        $overdue = [];
        foreach ($rows as $invoice) {
            $summary = $this->toSummary($invoice, $refDate);
            if ($summary->balanceAmount > 0 && $summary->isOverdue) {
                $overdue[] = $summary;
            }
        }

        return array_slice($overdue, 0, max(1, $limit));
    }

    public function hasOverdue(string $organizationId, ?string $asOfDate = null): bool
    {
        $invoices = $this->overdueInvoices($organizationId, $this->referenceDate($asOfDate))
            ->lazyById(30);

        return $invoices->first(static fn (BillingInvoice $invoice): bool => $invoice->computedBalanceAmount() > 0) !== null;
    }

    /** @return Builder<BillingInvoice> */
    private function overdueInvoices(string $organizationId, DateTimeImmutable $reference): Builder
    {
        return BillingInvoice::query()
            ->where('organization_id', $organizationId)
            ->whereIn('status', ['issued', 'partially_paid', 'partially_credited'])
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<', $reference->format('Y-m-d'))
            ->withSum('allocations', 'amount')
            ->withSum(['creditNotes' => static fn (Builder $credits): Builder => $credits->where('status', 'issued')], 'amount');
    }

    public function customerTotals(
        string $organizationId,
        string $customerId,
        string $currency = 'XAF',
        ?string $asOfDate = null,
    ): CustomerReceivablesTotals {
        $currency = strtoupper($currency);
        $refDate = $this->referenceDate($asOfDate);

        $invoices = BillingInvoice::query()
            ->where('organization_id', $organizationId)
            ->where('customer_id', $customerId)
            ->where('currency', $currency)
            ->whereNotIn('status', ['draft', 'cancelled'])
            ->withSum('allocations', 'amount')
            ->get();

        $openCount = 0;
        $overdueCount = 0;
        $totalBilled = 0;
        $totalPaid = 0;
        $totalOutstanding = 0;
        $totalOverdue = 0;

        foreach ($invoices as $invoice) {
            $summary = $this->toSummary($invoice, $refDate);
            $totalBilled += $summary->totalAmount;
            $totalPaid += $summary->paidAmount;

            if (in_array($summary->status, ['issued', 'partially_paid', 'partially_credited'], true) && $summary->balanceAmount > 0) {
                $openCount++;
                $totalOutstanding += $summary->balanceAmount;
                if ($summary->isOverdue) {
                    $overdueCount++;
                    $totalOverdue += $summary->balanceAmount;
                }
            }
        }

        $unallocatedCredit = (int) BillingPayment::query()
            ->where('organization_id', $organizationId)
            ->where('customer_id', $customerId)
            ->where('currency', $currency)
            ->sum('unallocated_amount');

        return new CustomerReceivablesTotals(
            customerId: $customerId,
            currency: $currency,
            openInvoicesCount: $openCount,
            overdueInvoicesCount: $overdueCount,
            totalBilledAmount: $totalBilled,
            totalPaidAmount: $totalPaid,
            totalOutstandingAmount: $totalOutstanding,
            totalOverdueAmount: $totalOverdue,
            unallocatedCreditAmount: $unallocatedCredit,
        );
    }

    public function organizationOutstandingTotal(string $organizationId, string $currency = 'XAF'): int
    {
        $currency = strtoupper($currency);
        $invoices = BillingInvoice::query()
            ->where('organization_id', $organizationId)
            ->where('currency', $currency)
            ->whereIn('status', ['issued', 'partially_paid', 'partially_credited'])
            ->withSum('allocations', 'amount')
            ->get();

        $total = 0;
        foreach ($invoices as $invoice) {
            $total += $invoice->computedBalanceAmount();
        }

        return $total;
    }

    public function toSummary(BillingInvoice $invoice, ?DateTimeImmutable $refDate = null): ReceivableSummary
    {
        $refDate ??= $this->referenceDate(null);
        $dueDate = $invoice->due_date?->format('Y-m-d');
        $paidAmount = $invoice->computedPaidAmount();
        $balance = $invoice->computedBalanceAmount();
        $isOverdue = false;
        $daysOverdue = 0;

        if ($dueDate !== null && $balance > 0 && in_array($invoice->status, ['issued', 'partially_paid', 'partially_credited'], true)) {
            $due = new DateTimeImmutable($dueDate.' 00:00:00');
            if ($due < $refDate) {
                $isOverdue = true;
                $daysOverdue = (int) $due->diff($refDate)->days;
            }
        }

        return new ReceivableSummary(
            invoiceId: (string) $invoice->id,
            organizationId: (string) $invoice->organization_id,
            invoiceNumber: (string) ($invoice->number ?? $invoice->id),
            customerId: (string) $invoice->customer_id,
            customerName: (string) ($invoice->customer_name ?? 'Client'),
            customerReference: null,
            currency: (string) $invoice->currency,
            status: (string) $invoice->status,
            totalAmount: (int) $invoice->total_amount,
            paidAmount: $paidAmount,
            balanceAmount: $balance,
            issueDate: $invoice->issue_date?->format('Y-m-d'),
            dueDate: $dueDate,
            isOverdue: $isOverdue,
            daysOverdue: $daysOverdue,
        );
    }

    private function referenceDate(?string $asOfDate): DateTimeImmutable
    {
        return new DateTimeImmutable(($asOfDate ?? now()->toDateString()).' 00:00:00');
    }
}
