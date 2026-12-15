<?php

declare(strict_types=1);

namespace Afree\Billing\Http\Controllers\Api;

use Afree\Billing\Application\Payment\CsvExporter;
use Afree\Billing\Application\Payment\DetectOverdueInvoicesService;
use Afree\Billing\Contracts\Dto\ReceivableSummary;
use Afree\Billing\Contracts\Services\ReceivablesQuery;
use Afree\Billing\Http\Resources\ReceivableResource;
use Afree\Billing\Security\BillingGate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class ReceivablesApiController
{
    public function __construct(private readonly BillingGate $gate) {}

    public function index(Request $request, ReceivablesQuery $receivables): JsonResponse
    {
        $organizationId = (string) $request->attributes->get('organization_id');
        abort_unless($this->gate->allows((int) $request->user()->id, $organizationId, 'billing.payment.read'), 403);

        $all = $this->resolveReceivables($request, $receivables, $organizationId, 500);
        $perPageInput = $request->query('per_page', $request->query('limit', 25));
        $perPage = min(100, max(1, (int) $perPageInput));
        $page = max(1, (int) $request->query('page', 1));
        $total = count($all);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $slice = array_slice($all, ($page - 1) * $perPage, $perPage);

        return response()->json([
            'data' => array_map(
                static fn (ReceivableSummary $r): array => (new ReceivableResource($r))->resolve($request),
                $slice,
            ),
            'meta' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => $lastPage,
            ],
        ]);
    }

    public function exportCsv(Request $request, ReceivablesQuery $receivables): Response
    {
        $organizationId = (string) $request->attributes->get('organization_id');
        abort_unless($this->gate->allows((int) $request->user()->id, $organizationId, 'billing.payment.read'), 403);

        return CsvExporter::exportReceivables(
            $this->resolveReceivables($request, $receivables, $organizationId, 1000),
        );
    }

    public function detectOverdue(Request $request, DetectOverdueInvoicesService $service): JsonResponse
    {
        $organizationId = (string) $request->attributes->get('organization_id');
        abort_unless($this->gate->allows((int) $request->user()->id, $organizationId, 'billing.payment.create'), 403);

        $asOf = is_string($request->input('as_of')) && $request->input('as_of') !== '' ? $request->input('as_of') : null;
        $events = $service->handle($organizationId, $asOf, $request->header('X-Correlation-Id'));

        return response()->json([
            'data' => [
                'published_count' => count($events),
                'events' => array_map(static fn ($event): array => $event->toArray(), $events),
            ],
        ]);
    }

    /** @return list<ReceivableSummary> */
    private function resolveReceivables(Request $request, ReceivablesQuery $receivables, string $organizationId, int $defaultLimit): array
    {
        $asOf = is_string($request->query('as_of')) && $request->query('as_of') !== '' ? $request->query('as_of') : null;
        $limit = min(1000, max(1, (int) $request->query('limit', $defaultLimit)));
        $customerId = is_string($request->query('customer_id')) && $request->query('customer_id') !== ''
            ? $request->query('customer_id')
            : null;

        return $request->boolean('overdue_only')
            ? $receivables->listOverdue($organizationId, $asOf, $limit)
            : $receivables->listOpenReceivables($organizationId, $customerId, $asOf, $limit);
    }
}
