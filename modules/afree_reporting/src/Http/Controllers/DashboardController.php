<?php

declare(strict_types=1);

namespace Afree\Reporting\Http\Controllers;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Organisation\Contracts\Services\OrganizationProfileQuery;
use Afree\Reporting\Application\Dashboard\DashboardActions;
use Afree\Reporting\Application\Report\DashboardSeries;
use Afree\Reporting\Application\Report\ReportDataSource;
use Afree\Reporting\Domain\Alert\LowStockRule;
use Afree\Reporting\Domain\Report\ReportCode;
use Afree\Reporting\Domain\Report\ReportFilter;
use Afree\Reporting\Domain\Report\ReportResult;
use Afree\Reporting\Domain\Report\ReportRuleViolation;
use Afree\Reporting\Security\ReportingGate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class DashboardController
{
    public function __construct(
        private readonly ReportingGate $gate,
        private readonly ReportDataSource $source,
        private readonly ModuleLifecycle $modules,
        private readonly DashboardSeries $series,
        private readonly DashboardActions $actions,
    ) {}

    public function index(Request $request): Response
    {
        $org = $this->authorizedOrg($request, 'reporting.dashboard.read');
        try {
            $query = $request->query();
            if (! array_key_exists('currency', $query) && app()->bound(OrganizationProfileQuery::class)) {
                $configured = app(OrganizationProfileQuery::class)->currencyFor($org, (string) config('reporting.default_currency', 'XAF'));
                if (in_array($configured, ['XAF', 'XOF', 'EUR', 'USD'], true)) {
                    $query['currency'] = $configured;
                }
            }
            $filter = ReportFilter::fromArray($query);

            $invoices = $this->source->build(ReportCode::InvoicesPayments, $org, $filter, realOnly: true);
            $sales = $this->source->build(ReportCode::Sales, $org, $filter, realOnly: true);

            return response()->view('reporting::dashboards.index', [
                'filter' => $filter, 'data' => $this->data($org, $filter, $invoices, $sales), 'problem' => null,
                'series' => $this->series->build($org, $filter, $invoices, $sales),
                'actions' => $this->actions->build($org, (int) $request->user()->id, $filter->timezone),
                'canReadReports' => $this->gate->allows((int) $request->user()->id, $org, ReportingGate::PERMISSION_REPORT_RUN),
            ]);
        } catch (ReportRuleViolation $exception) {
            return response()->view('reporting::dashboards.index', [
                'filter' => ReportFilter::fromArray([]), 'data' => null,
                'problem' => $this->problem($exception), 'canReadReports' => false, 'series' => [], 'actions' => null,
            ], $exception->status);
        }
    }

    public function kpis(Request $request): JsonResponse
    {
        $org = $this->authorizedOrg($request, 'reporting.kpi.read');
        try {
            return response()->json(['data' => $this->data($org, ReportFilter::fromArray($request->query()))]);
        } catch (ReportRuleViolation $exception) {
            return response()->json(['message' => $this->problem($exception), 'code' => $exception->errorCode], $exception->status);
        }
    }

    public function dashboards(Request $request): JsonResponse
    {
        $this->authorizedOrg($request, 'reporting.dashboard.read');

        return response()->json(['data' => [[
            'code' => 'overview', 'url' => route('reporting.dashboard'),
            'widgets' => ['invoiced_total', 'paid_total', 'remaining_total', 'orders_count', 'stock_low_count'],
        ]]]);
    }

    private function authorizedOrg(Request $request, string $permission): string
    {
        $org = $request->attributes->get('organization_id');
        abort_unless(is_string($org) && $this->gate->allows((int) $request->user()->id, $org, $permission), 403);

        return $org;
    }

    private function problem(ReportRuleViolation $exception): string
    {
        return __('reporting::reporting.errors.'.str_replace('reporting.', '', $exception->errorCode));
    }

    private function data(string $org, ReportFilter $filter, ?ReportResult $invoices = null, ?ReportResult $sales = null): array
    {
        $invoices ??= $this->source->build(ReportCode::InvoicesPayments, $org, $filter);
        $sales ??= $this->source->build(ReportCode::Sales, $org, $filter);
        $stockAvailable = in_array('afree_inventory', $this->modules->activeModuleIds($org), true)
            && Schema::hasTable('reporting_alerts');
        $count = null;
        $updated = null;
        if ($stockAvailable) {
            $alerts = DB::table('reporting_alerts')->where('organization_id', $org)->where('rule_code', LowStockRule::CODE);
            $count = (clone $alerts)->whereNotNull('active_key')->count();
            $updated = $alerts->max('updated_at');
        }

        return [
            'filters' => $filter->toArray(),
            'currency' => $invoices->currency,
            'sources' => [
                'invoices' => ['state' => $invoices->sourceStatus, 'updated_at' => $invoices->lastUpdatedAt],
                'sales' => ['state' => $sales->sourceStatus, 'updated_at' => $sales->lastUpdatedAt],
                'stock' => ['state' => ! $stockAvailable ? 'unavailable' : ($count === 0 ? 'active_empty' : 'active'), 'updated_at' => $updated],
            ],
            'values' => $invoices->summary + ['orders_count' => $sales->summary['orders_count'], 'stock_low_count' => $count],
            'formatted' => [
                'invoiced_total' => $invoices->formatAmount($invoices->summary['invoiced_total']),
                'paid_total' => $invoices->formatAmount($invoices->summary['paid_total']),
                'remaining_total' => $invoices->formatAmount($invoices->summary['remaining_total']),
            ],
        ];
    }
}
