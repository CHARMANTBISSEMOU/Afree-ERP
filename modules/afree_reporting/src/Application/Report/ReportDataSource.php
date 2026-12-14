<?php

declare(strict_types=1);

namespace Afree\Reporting\Application\Report;

use Afree\Reporting\Domain\Report\ReportCode;
use Afree\Reporting\Domain\Report\ReportFilter;
use Afree\Reporting\Domain\Report\ReportResult;
use DateTimeImmutable;
use DateTimeZone;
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
    public function build(ReportCode $code, string $organizationId, ReportFilter $filter): ReportResult
    {
        return match ($code) {
            ReportCode::Sales => $this->buildSalesReport($organizationId, $filter),
            ReportCode::InvoicesPayments => $this->buildInvoicesPaymentsReport($organizationId, $filter),
        };
    }

    private function buildSalesReport(string $organizationId, ReportFilter $filter): ReportResult
    {
        $currency = (string) config('reporting.default_currency', 'FCFA');
        $columns = [
            __('reporting::reporting.reports.sales.columns.date'),
            __('reporting::reporting.reports.sales.columns.reference'),
            __('reporting::reporting.reports.sales.columns.customer'),
            __('reporting::reporting.reports.sales.columns.status'),
            __('reporting::reporting.reports.sales.columns.amount'),
        ];

        $sourceState = $this->resolveSourceState($organizationId, 'afree_sales', 'reporting_fact_sales');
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

        if (Schema::hasTable('reporting_fact_sales') && config('reporting.data_mode', 'auto') !== 'demo') {
            $records = DB::table('reporting_fact_sales')
                ->where('organization_id', $organizationId)
                ->whereBetween('occurred_at', [$filter->startUtc()->format('Y-m-d H:i:s'), $filter->endUtc()->format('Y-m-d H:i:s')])
                ->orderBy('occurred_at')
                ->get();

            $rows = [];
            $totalAmount = 0;
            foreach ($records as $record) {
                $amount = (int) ($record->total_amount ?? $record->amount ?? 0);
                $totalAmount += $amount;
                $rows[] = [
                    $this->formatDateInTimezone((string) $record->occurred_at, $filter->timezone),
                    (string) ($record->order_reference ?? $record->reference ?? $record->source_id ?? ''),
                    (string) ($record->customer_label ?? __('reporting::reporting.common.not_provided')),
                    (string) ($record->status ?? 'validated'),
                    $amount,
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

    private function buildInvoicesPaymentsReport(string $organizationId, ReportFilter $filter): ReportResult
    {
        $currency = (string) config('reporting.default_currency', 'FCFA');
        $columns = [
            __('reporting::reporting.reports.invoices_payments.columns.date'),
            __('reporting::reporting.reports.invoices_payments.columns.invoice'),
            __('reporting::reporting.reports.invoices_payments.columns.customer'),
            __('reporting::reporting.reports.invoices_payments.columns.invoiced'),
            __('reporting::reporting.reports.invoices_payments.columns.paid'),
            __('reporting::reporting.reports.invoices_payments.columns.remaining'),
            __('reporting::reporting.reports.invoices_payments.columns.status'),
        ];

        $sourceState = $this->resolveSourceState($organizationId, 'afree_billing', 'reporting_fact_invoices');
        if ($sourceState === 'unavailable') {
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

        if (Schema::hasTable('reporting_fact_invoices') && config('reporting.data_mode', 'auto') !== 'demo') {
            $records = DB::table('reporting_fact_invoices')
                ->where('organization_id', $organizationId)
                ->whereBetween('issued_at', [$filter->startUtc()->format('Y-m-d H:i:s'), $filter->endUtc()->format('Y-m-d H:i:s')])
                ->orderBy('issued_at')
                ->get();

            $rows = [];
            $invoicedTotal = 0;
            $paidTotal = 0;
            $remainingTotal = 0;

            foreach ($records as $record) {
                $status = (string) ($record->status ?? 'issued');
                // Les brouillons ne comptent pas comme des factures réellement émises (cahier §4).
                if ($status === 'draft') {
                    continue;
                }

                $invoiced = (int) ($record->net_amount ?? $record->invoiced_amount ?? 0);
                $paid = (int) ($record->allocated_paid_amount ?? $record->paid_amount ?? 0);
                $remaining = $status === 'cancelled' ? 0 : max(0, $invoiced - $paid);

                $invoicedTotal += $invoiced;
                $paidTotal += $paid;
                $remainingTotal += $remaining;

                $rows[] = [
                    $this->formatDateInTimezone((string) $record->issued_at, $filter->timezone),
                    (string) ($record->invoice_number ?? $record->reference ?? $record->source_id ?? ''),
                    (string) ($record->customer_label ?? __('reporting::reporting.common.not_provided')),
                    $invoiced,
                    $paid,
                    $remaining,
                    $status,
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

    private function resolveSourceState(string $organizationId, string $sourceModuleId, string $factTable): string
    {
        $mode = (string) config('reporting.data_mode', 'auto');
        if ($mode === 'facts' && ! Schema::hasTable($factTable)) {
            return 'unavailable';
        }

        $override = config('reporting.source_overrides.'.$sourceModuleId);
        if (is_string($override) && in_array($override, ['active', 'unavailable', 'delayed'], true)) {
            return $override;
        }

        $installedState = DB::table('base_module_installations')
            ->where('organization_id', $organizationId)
            ->where('module_id', $sourceModuleId)
            ->value('state');

        if ($installedState === 'active') {
            return 'active';
        }

        // Si la table de faits existe déjà et contient des lignes pour cette organisation, la source est active.
        if (Schema::hasTable($factTable) && DB::table($factTable)->where('organization_id', $organizationId)->exists()) {
            return 'active';
        }

        return 'unavailable';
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

    private function currentTimestamp(string $timezone): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone($timezone)))->format('Y-m-d H:i:s');
    }
}
