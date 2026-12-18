<?php

declare(strict_types=1);

namespace Afree\Reporting\Application\Report;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Billing\Contracts\Services\PaymentQuery;
use Afree\Reporting\Domain\Report\ReportCurrency;
use Afree\Reporting\Domain\Report\ReportCode;
use Afree\Reporting\Domain\Report\ReportFilter;
use Afree\Reporting\Domain\Report\ReportResult;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lit les données de lecture propres au module Pilotage (tables reporting_fact_* du Lot B
 * si elles existent, ou jeu de démonstration fictif tant que les producteurs sont en cours de raccordement).
 *
 * Ne lit jamais directement les tables d'un autre module métier (cahier des charges §5).
 */
final class ReportDataSource
{
    public function __construct(private readonly ModuleLifecycle $modules, private readonly InvoiceBalances $balances) {}

    public function build(ReportCode $code, string $organizationId, ReportFilter $filter, bool $realOnly = false): ReportResult
    {
        return match ($code) {
            ReportCode::Sales => $this->buildSalesReport($organizationId, $filter, $realOnly),
            ReportCode::InvoicesPayments => $this->buildInvoicesPaymentsReport($organizationId, $filter, $realOnly),
        };
    }

    private function buildSalesReport(string $organizationId, ReportFilter $filter, bool $realOnly): ReportResult
    {
        $currency = $filter->currency;
        $columns = [
            __('reporting::reporting.reports.sales.columns.date'),
            __('reporting::reporting.reports.sales.columns.reference'),
            __('reporting::reporting.reports.sales.columns.customer'),
            __('reporting::reporting.reports.sales.columns.status'),
            __('reporting::reporting.reports.sales.columns.amount'),
        ];

        $sourceState = $this->resolveSourceState($organizationId, 'afree_sales', 'reporting_fact_sales', $realOnly);
        if ($sourceState === 'unavailable') {
            return new ReportResult(
                code: ReportCode::Sales,
                organizationId: $organizationId,
                filter: $filter,
                currency: $currency,
                sourceStatus: 'unavailable',
                lastUpdatedAt: null,
                summary: ['orders_count' => null, 'total_amount' => null],
                columns: $columns,
                rows: [],
            );
        }

        if (Schema::hasTable('reporting_fact_sales') && ! $this->usesDemoData($realOnly)) {
            $records = $this->period(
                DB::table('reporting_fact_sales')->where('organization_id', $organizationId)->where('currency', $currency),
                $filter,
            )->orderBy('occurred_at')->get();

            $rows = [];
            $sourceDocumentIds = [];
            $totalsByDate = [];
            $totalAmount = 0;
            foreach ($records as $record) {
                $amount = (int) $record->amount;
                $totalAmount += $amount;
                $sourceDocumentIds[] = (string) $record->order_id;
                $date = $this->formatDateInTimezone((string) $record->occurred_at, $filter->timezone);
                if ($realOnly) {
                    $totalsByDate[$date] = ($totalsByDate[$date] ?? 0) + 1;
                }
                $rows[] = [
                    $date,
                    (string) ($record->order_reference ?? $record->order_id),
                    (string) ($record->customer_label ?? __('reporting::reporting.common.not_provided')),
                    (string) ($record->status ?? 'validated'),
                    $this->displayAmount($amount, $currency),
                ];
            }

            return new ReportResult(
                code: ReportCode::Sales,
                organizationId: $organizationId,
                filter: $filter,
                currency: $currency,
                sourceStatus: $this->finalizeStatus($sourceState, count($rows)),
                lastUpdatedAt: $this->latest($records->max('occurred_at'), $filter),
                summary: ['orders_count' => count($rows), 'total_amount' => $totalAmount],
                columns: $columns,
                rows: $rows,
                sourceDocumentIds: $sourceDocumentIds,
                totalsByDate: $totalsByDate,
            );
        }

        $demoRows = $this->filterDemoSales($filter);
        $totalAmount = 0;
        $rows = [];
        foreach ($demoRows as $item) {
            $totalAmount += $item['amount'];
            $rows[] = [
                $item['date'],
                $item['reference'],
                $item['customer'],
                $item['status'],
                $item['amount'],
            ];
        }

        return new ReportResult(
            code: ReportCode::Sales,
            organizationId: $organizationId,
            filter: $filter,
            currency: $currency,
            sourceStatus: $this->finalizeStatus($sourceState, count($rows)),
            lastUpdatedAt: $this->currentTimestamp($filter->timezone),
            summary: ['orders_count' => count($rows), 'total_amount' => $totalAmount],
            columns: $columns,
            rows: $rows,
        );
    }

    private function buildInvoicesPaymentsReport(string $organizationId, ReportFilter $filter, bool $realOnly): ReportResult
    {
        $currency = $filter->currency;
        $columns = [
            __('reporting::reporting.reports.invoices_payments.columns.date'),
            __('reporting::reporting.reports.invoices_payments.columns.invoice'),
            __('reporting::reporting.reports.invoices_payments.columns.customer'),
            __('reporting::reporting.reports.invoices_payments.columns.invoiced'),
            __('reporting::reporting.reports.invoices_payments.columns.paid'),
            __('reporting::reporting.reports.invoices_payments.columns.remaining'),
            __('reporting::reporting.reports.invoices_payments.columns.status'),
        ];

        $sourceState = $this->resolveSourceState($organizationId, 'afree_billing', 'reporting_fact_invoices', $realOnly);
        if ($sourceState === 'unavailable' || (! $this->usesDemoData($realOnly) && ! app()->bound(PaymentQuery::class))) {
            return new ReportResult(
                code: ReportCode::InvoicesPayments,
                organizationId: $organizationId,
                filter: $filter,
                currency: $currency,
                sourceStatus: 'unavailable',
                lastUpdatedAt: null,
                summary: ['invoiced_total' => null, 'paid_total' => null, 'remaining_total' => null],
                columns: $columns,
                rows: [],
            );
        }

        if (Schema::hasTable('reporting_fact_invoices') && ! $this->usesDemoData($realOnly)) {
            $records = DB::table('reporting_fact_invoices')
                ->where('organization_id', $organizationId)
                ->where('currency', $currency)
                ->where(function (Builder $query) use ($filter): void {
                    $query->whereBetween('issued_on', [$filter->dateFrom, $filter->dateTo])
                        ->orWhere(function (Builder $legacy) use ($filter): void {
                            $this->period($legacy->whereNull('issued_on'), $filter);
                        });
                })
                ->orderBy('occurred_at')
                ->get();

            $rows = [];
            $sourceDocumentIds = [];
            $totalsByDate = [];
            $invoicedTotal = 0;
            $paidTotal = 0;
            $remainingTotal = 0;

            foreach ($records as $record) {
                $balance = $this->balances->read($organizationId, (string) $record->invoice_id, $currency, (int) $record->amount);
                $status = $balance['status'];
                if ($status === 'draft') {
                    continue;
                }

                $invoiced = $status === 'cancelled' ? 0 : (int) $record->amount;
                $paid = $balance['paid'];
                $remaining = $balance['outstanding'];

                $invoicedTotal += $invoiced;
                $paidTotal += $paid;
                $remainingTotal += $remaining;
                $sourceDocumentIds[] = (string) $record->invoice_id;

                $date = $record->issued_on ?? $this->formatDateInTimezone((string) $record->occurred_at, $filter->timezone);
                if ($realOnly) {
                    $totalsByDate[$date] = ($totalsByDate[$date] ?? 0) + $invoiced;
                }
                $rows[] = [
                    $date,
                    (string) ($record->invoice_number ?? $balance['number'] ?? $record->invoice_id),
                    $balance['customer'] ?? __('reporting::reporting.common.not_provided'),
                    $this->displayAmount($invoiced, $currency),
                    $this->displayAmount($paid, $currency),
                    $this->displayAmount($remaining, $currency),
                    $status,
                ];
            }

            return new ReportResult(
                code: ReportCode::InvoicesPayments,
                organizationId: $organizationId,
                filter: $filter,
                currency: $currency,
                sourceStatus: $this->finalizeStatus($sourceState, count($rows)),
                lastUpdatedAt: $this->latest($records->max('occurred_at'), $filter),
                summary: [
                    'invoiced_total' => $invoicedTotal,
                    'paid_total' => $paidTotal,
                    'remaining_total' => $remainingTotal,
                ],
                columns: $columns,
                rows: $rows,
                sourceDocumentIds: $sourceDocumentIds,
                totalsByDate: $totalsByDate,
            );
        }

        $demoRows = $this->filterDemoInvoices($filter);
        $invoicedTotal = 0;
        $paidTotal = 0;
        $remainingTotal = 0;
        $rows = [];

        foreach ($demoRows as $item) {
            $remaining = $item['status'] === 'Annulée' ? 0 : max(0, $item['invoiced'] - $item['paid']);
            $invoicedTotal += $item['invoiced'];
            $paidTotal += $item['paid'];
            $remainingTotal += $remaining;

            $rows[] = [
                $item['date'],
                $item['invoice'],
                $item['customer'],
                $item['invoiced'],
                $item['paid'],
                $remaining,
                $item['status'],
            ];
        }

        return new ReportResult(
            code: ReportCode::InvoicesPayments,
            organizationId: $organizationId,
            filter: $filter,
            currency: $currency,
            sourceStatus: $this->finalizeStatus($sourceState, count($rows)),
            lastUpdatedAt: $this->currentTimestamp($filter->timezone),
            summary: [
                'invoiced_total' => $invoicedTotal,
                'paid_total' => $paidTotal,
                'remaining_total' => $remainingTotal,
            ],
            columns: $columns,
            rows: $rows,
        );
    }

    private function resolveSourceState(string $organizationId, string $sourceModuleId, string $factTable, bool $realOnly): string
    {
        if (! in_array($sourceModuleId, $this->modules->activeModuleIds($organizationId), true)) {
            return 'unavailable';
        }

        if ($this->usesDemoData($realOnly)) {
            return 'active';
        }

        return Schema::hasTable($factTable) ? 'active' : 'unavailable';
    }

    private function usesDemoData(bool $realOnly): bool
    {
        return ! $realOnly && app()->environment('local', 'testing') && config('reporting.data_mode') === 'demo';
    }

    private function finalizeStatus(string $baseState, int $rowCount): string
    {
        if ($baseState === 'delayed') {
            return 'delayed';
        }

        return $rowCount === 0 ? 'active_empty' : 'active';
    }

    /** @return list<array{date: string, reference: string, customer: string, status: string, amount: int}> */
    private function filterDemoSales(ReportFilter $filter): array
    {
        $yearMonth = (new DateTimeImmutable('now', new DateTimeZone($filter->timezone)))->format('Y-m');
        $dataset = [
            ['date' => $yearMonth.'-05', 'reference' => 'CMD-2026-001', 'customer' => 'École Les Acacias', 'status' => 'Validée', 'amount' => 50000],
            ['date' => $yearMonth.'-10', 'reference' => 'CMD-2026-002', 'customer' => 'Librairie du Marché', 'status' => 'Validée', 'amount' => 25000],
        ];

        return array_values(array_filter(
            $dataset,
            static fn (array $row): bool => $row['date'] >= $filter->dateFrom && $row['date'] <= $filter->dateTo,
        ));
    }

    /** @return list<array{date: string, invoice: string, customer: string, invoiced: int, paid: int, status: string}> */
    private function filterDemoInvoices(ReportFilter $filter): array
    {
        $yearMonth = (new DateTimeImmutable('now', new DateTimeZone($filter->timezone)))->format('Y-m');
        $dataset = [
            ['date' => $yearMonth.'-05', 'invoice' => 'EX-001', 'customer' => 'École Les Acacias', 'invoiced' => 50000, 'paid' => 20000, 'status' => 'Partiellement payée'],
            ['date' => $yearMonth.'-10', 'invoice' => 'EX-002', 'customer' => 'Librairie du Marché', 'invoiced' => 25000, 'paid' => 25000, 'status' => 'Soldée'],
        ];

        return array_values(array_filter(
            $dataset,
            static fn (array $row): bool => $row['date'] >= $filter->dateFrom && $row['date'] <= $filter->dateTo,
        ));
    }

    private function formatDateInTimezone(string $utcDateTime, string $timezone): string
    {
        try {
            return (new DateTimeImmutable($utcDateTime, new DateTimeZone('UTC')))
                ->setTimezone(new DateTimeZone($timezone))
                ->format('Y-m-d');
        } catch (\Throwable) {
            return substr($utcDateTime, 0, 10);
        }
    }

    private function period(Builder $query, ReportFilter $filter): Builder
    {
        $from = $filter->startUtc();
        $until = $filter->endUtc()->modify('+1 second');
        if (DB::getDriverName() === 'sqlite') {
            // The older projections may contain ISO timestamps with a T separator.
            return $query->whereRaw("strftime('%Y-%m-%d %H:%M:%f', occurred_at) >= ? AND strftime('%Y-%m-%d %H:%M:%f', occurred_at) < ?", [
                $from->format('Y-m-d H:i:s.v'), $until->format('Y-m-d H:i:s.v'),
            ]);
        }

        return $query->where('occurred_at', '>=', $from->format('Y-m-d H:i:s'))
            ->where('occurred_at', '<', $until->format('Y-m-d H:i:s'));
    }

    private function latest(?string $stamp, ReportFilter $filter): ?string
    {
        return $stamp === null ? null : $this->formatDateInTimezone($stamp, $filter->timezone);
    }

    private function displayAmount(int $amount, string $currency): int|string
    {
        return in_array($currency, ['XAF', 'XOF'], true) ? $amount : ReportCurrency::decimal($amount, $currency);
    }

    private function currentTimestamp(string $timezone): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone($timezone)))->format('Y-m-d H:i:s');
    }
}
