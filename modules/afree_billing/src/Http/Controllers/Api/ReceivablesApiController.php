<?php

declare(strict_types=1);

namespace Afree\Billing\Http\Controllers\Api;

use Afree\Billing\Application\Payment\DetectOverdueInvoicesService;
use Afree\Billing\Contracts\Services\ReceivablesQuery;
use Afree\Billing\Http\Resources\ReceivableResource;
use Afree\Billing\Security\BillingGate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ReceivablesApiController
{
    public function __construct(private readonly BillingGate $gate) {}

    public function index(Request $request, ReceivablesQuery $receivables): JsonResponse
    {
        $organizationId = (string) $request->attributes->get('organization_id');
        abort_unless($this->gate->allows((int) $request->user()->id, $organizationId, 'billing.payment.read'), 403);

        $asOf = is_string($request->query('as_of')) && $request->query('as_of') !== ''
            ? $request->query('as_of')
            : null;
        $limit = min(200, max(1, (int) $request->query('limit', 100)));

        $items = $request->boolean('overdue_only')
            ? $receivables->listOverdue($organizationId, $asOf, $limit)
            : $receivables->listOpenReceivables(
                $organizationId,
                is_string($request->query('customer_id')) && $request->query('customer_id') !== '' ? $request->query('customer_id') : null,
                $asOf,
                $limit,
            );

        return response()->json([
            'data' => array_map(static fn ($item): array => ReceivableResource::make($item), $items),
        ]);
    }

    public function detectOverdue(Request $request, DetectOverdueInvoicesService $service): JsonResponse
    {
        $organizationId = (string) $request->attributes->get('organization_id');
        abort_unless($this->gate->allows((int) $request->user()->id, $organizationId, 'billing.payment.create'), 403);

        $asOf = is_string($request->input('as_of')) && $request->input('as_of') !== ''
            ? $request->input('as_of')
            : null;

        $events = $service->handle($organizationId, $asOf, $request->header('X-Correlation-Id'));

        return response()->json([
            'data' => [
                'published_count' => count($events),
                'events' => array_map(static fn ($event): array => $event->toArray(), $events),
            ],
        ]);
    }
}
