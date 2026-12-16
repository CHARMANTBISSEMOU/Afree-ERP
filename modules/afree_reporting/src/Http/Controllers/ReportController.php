<?php

declare(strict_types=1);

namespace Afree\Reporting\Http\Controllers;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Base\Tenancy\OrganizationContext;
use Afree\Reporting\Application\Report\ExportReport;
use Afree\Reporting\Application\Report\ReportDataSource;
use Afree\Reporting\Application\Report\RunReport;
use Afree\Reporting\Domain\Report\ReportCode;
use Afree\Reporting\Domain\Report\ReportFilter;
use Afree\Reporting\Domain\Report\ReportResult;
use Afree\Reporting\Domain\Report\ReportRuleViolation;
use Afree\Reporting\Domain\Report\ReportRun;
use Afree\Reporting\Http\Requests\RunReportRequest;
use Afree\Reporting\Http\Resources\ReportRunResource;
use Afree\Reporting\Security\ReportingGate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Contrôleur des écrans et endpoints API de rapports et exports (Lot D).
 */
final class ReportController
{
    public function __construct(
        private readonly ReportingGate $gate,
        private readonly OrganizationContext $context,
    ) {}

    public function index(Request $request): View
    {
        $orgId = $this->org($request);
        $userId = $this->userId($request);
        abort_unless($this->gate->allows($userId, $orgId, ReportingGate::PERMISSION_REPORT_RUN), 403);

        $recentRuns = ReportRun::query()
            ->forOrganization($orgId)
            ->orderByDesc('created_at')
            ->limit(10)
            ->get();

        return view('reporting::reports.index', [
            'reports' => ReportCode::cases(),
            'recentRuns' => $recentRuns,
            'canExport' => $this->gate->allows($userId, $orgId, ReportingGate::PERMISSION_EXPORT_RUN),
        ]);
    }

    public function show(Request $request, ReportDataSource $source, string $code): View
    {
        $orgId = $this->org($request);
        $userId = $this->userId($request);
        abort_unless($this->gate->allows($userId, $orgId, ReportingGate::PERMISSION_REPORT_RUN), 403);

        try {
            $reportCode = ReportCode::fromInput($code);
            $filter = ReportFilter::fromArray($request->query());
        } catch (ReportRuleViolation $e) {
            if ($e->status === 404) {
                abort(404);
            }

            return view('reporting::reports.show', [
                'reportCode' => ReportCode::tryFrom($code) ?? ReportCode::Sales,
                'result' => null,
                'filter' => ReportFilter::fromArray([]),
                'canExport' => $this->gate->allows($userId, $orgId, ReportingGate::PERMISSION_EXPORT_RUN),
                'errorMessage' => $this->errorMessage($e),
            ]);
        }

        $result = $source->build($reportCode, $orgId, $filter);

        return view('reporting::reports.show', [
            'reportCode' => $reportCode,
            'result' => $result,
            'sourceLinks' => $this->sourceLinks($result, $userId),
            'filter' => $filter,
            'canExport' => $this->gate->allows($userId, $orgId, ReportingGate::PERMISSION_EXPORT_RUN),
            'errorMessage' => null,
        ]);
    }

    /** @return array<int, string> */
    private function sourceLinks(ReportResult $result, int $userId): array
    {
        if ($result->sourceDocumentIds === []) {
            return [];
        }

        [$route, $parameter, $permissions] = match ($result->code) {
            ReportCode::Sales => ['sales.orders.show', 'orderId', [ModuleLifecycle::permission('afree_sales'), 'sales.order.read']],
            ReportCode::InvoicesPayments => ['billing.invoices.show', 'invoice', ['billing.invoice.read']],
        };

        if (! Route::has($route)) {
            return [];
        }
        foreach ($permissions as $permission) {
            if (! $this->context->permits($userId, $result->organizationId, $permission)) {
                return [];
            }
        }

        $links = [];
        foreach ($result->sourceDocumentIds as $position => $documentId) {
            if (Str::isUuid($documentId)) {
                $links[$position] = route($route, [$parameter => $documentId]);
            }
        }

        return $links;
    }

    public function run(RunReportRequest $request, RunReport $runner, string $code): JsonResponse
    {
        $orgId = $this->org($request);
        $userId = $this->userId($request);
        abort_unless($this->gate->allows($userId, $orgId, ReportingGate::PERMISSION_REPORT_RUN), 403);

        try {
            $reportCode = ReportCode::fromInput($code);
            $filter = $request->toFilter();
        } catch (ReportRuleViolation $e) {
            if ($e->status === 404) {
                abort(404);
            }

            $message = $this->errorMessage($e);

            return response()->json([
                'code' => $e->errorCode,
                'message' => $message,
                'errors' => [$e->field => [$message]],
            ], $e->status);
        }

        ['run' => $run, 'result' => $result] = $runner->handle($orgId, $userId, $reportCode, $filter, 'screen');

        return (new ReportRunResource($run, $result))->response()->setStatusCode(201);
    }

    public function export(Request $request, ExportReport $exporter, string $code): Response|JsonResponse
    {
        $orgId = $this->org($request);
        $userId = $this->userId($request);
        abort_unless($this->gate->allows($userId, $orgId, ReportingGate::PERMISSION_REPORT_RUN), 403);
        abort_unless($this->gate->allows($userId, $orgId, ReportingGate::PERMISSION_EXPORT_RUN), 403);

        try {
            $reportCode = ReportCode::fromInput($code);
            $filter = $this->resolveExportFilter($request, $orgId, $reportCode);
            $format = (string) $request->query('format', 'csv');
            $exported = $exporter->handle($orgId, $userId, $reportCode, $filter, $format);
        } catch (ReportRuleViolation $e) {
            if ($e->status === 404) {
                abort(404);
            }

            $message = $this->errorMessage($e);

            return response()->json([
                'code' => $e->errorCode,
                'message' => $message,
                'errors' => [$e->field => [$message]],
            ], $e->status);
        }

        return response($exported['content'], 200, [
            'Content-Type' => $exported['content_type'],
            'Content-Disposition' => 'attachment; filename="'.$exported['filename'].'"',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function resolveExportFilter(Request $request, string $organizationId, ReportCode $code): ReportFilter
    {
        $runId = $request->query('run_id');
        if (is_string($runId) && $runId !== '') {
            $run = ReportRun::query()
                ->forOrganization($organizationId)
                ->where('report_code', $code->value)
                ->findOrFail($runId);

            return ReportFilter::fromArray(is_array($run->filters) ? $run->filters : []);
        }

        return ReportFilter::fromArray($request->query());
    }

    private function errorMessage(ReportRuleViolation $e): string
    {
        $key = str_starts_with($e->errorCode, 'reporting.') ? substr($e->errorCode, strlen('reporting.')) : $e->errorCode;

        return __('reporting::reporting.errors.'.$key);
    }

    private function org(Request $request): string
    {
        return (string) $request->attributes->get('organization_id');
    }

    private function userId(Request $request): int
    {
        return (int) $request->user()->id;
    }
}
