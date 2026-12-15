<?php

declare(strict_types=1);

namespace Afree\Billing\Http\Controllers\Api;

use Afree\Billing\Application\Payment\AllocatePayment;
use Afree\Billing\Application\Payment\CsvExporter;
use Afree\Billing\Application\Payment\RecordPayment;
use Afree\Billing\Contracts\Services\PaymentQuery;
use Afree\Billing\Http\Requests\AllocatePaymentRequest;
use Afree\Billing\Http\Requests\StorePaymentRequest;
use Afree\Billing\Http\Resources\PaymentResource;
use Afree\Billing\Infrastructure\Models\BillingPayment;
use Afree\Billing\Infrastructure\Repositories\EloquentPaymentQuery;
use Afree\Billing\Security\BillingGate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class PaymentApiController
{
    public function __construct(
        private readonly BillingGate $gate,
        private readonly EloquentPaymentQuery $paymentQuery,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $organizationId = (string) $request->attributes->get('organization_id');
        abort_unless($this->gate->allows((int) $request->user()->id, $organizationId, 'billing.payment.read'), 403);

        $perPageInput = $request->query('per_page', $request->query('limit', 25));
        $perPage = min(100, max(1, (int) $perPageInput));

        $paginator = $this->filteredQuery($request, $organizationId)
            ->orderByDesc('payment_date')
            ->orderByDesc('created_at')
            ->paginate($perPage)
            ->withQueryString();

        $items = array_map(
            fn (BillingPayment $p): array => (new PaymentResource($this->paymentQuery->toSummary($p)))->resolve($request),
            $paginator->items(),
        );

        return response()->json([
            'data' => $items,
            'meta' => [
                'page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
            'links' => [
                'first' => $paginator->url(1),
                'last' => $paginator->url($paginator->lastPage()),
                'prev' => $paginator->previousPageUrl(),
                'next' => $paginator->nextPageUrl(),
            ],
        ]);
    }

    public function exportCsv(Request $request): Response
    {
        $organizationId = (string) $request->attributes->get('organization_id');
        abort_unless($this->gate->allows((int) $request->user()->id, $organizationId, 'billing.payment.read'), 403);

        $summaries = $this->filteredQuery($request, $organizationId)
            ->orderByDesc('payment_date')
            ->orderByDesc('created_at')
            ->limit(1000)
            ->get()
            ->map(fn (BillingPayment $payment) => $this->paymentQuery->toSummary($payment))
            ->all();

        return CsvExporter::exportPayments($summaries);
    }

    public function show(Request $request, string $payment, PaymentQuery $payments): JsonResponse
    {
        $organizationId = (string) $request->attributes->get('organization_id');
        abort_unless($this->gate->allows((int) $request->user()->id, $organizationId, 'billing.payment.read'), 403);

        $summary = $payments->findById($organizationId, $payment);
        abort_if($summary === null, 404);

        return response()->json([
            'data' => (new PaymentResource($summary))->resolve($request),
        ]);
    }

    public function store(StorePaymentRequest $request, RecordPayment $recordPayment): JsonResponse
    {
        $organizationId = (string) $request->attributes->get('organization_id');
        $userId = (int) $request->user()->id;
        abort_unless($this->gate->allows($userId, $organizationId, 'billing.payment.create'), 403);

        $result = $recordPayment->handle(
            organizationId: $organizationId,
            customerId: (string) $request->validated('customer_id'),
            paymentDate: (string) $request->validated('payment_date'),
            methodCode: (string) $request->validated('method_code'),
            amount: $request->resolvedAmount(),
            currency: $request->resolvedCurrency(),
            reference: $request->validated('reference'),
            idempotencyKey: (string) $request->validated('idempotency_key'),
            notes: $request->validated('notes'),
            actorUserId: $userId,
            correlationId: $request->header('X-Correlation-Id'),
            allocations: $request->resolvedAllocations(),
        );

        $response = response()->json([
            'data' => (new PaymentResource($result['payment']))->resolve($request),
            'meta' => [
                'replayed' => $result['replayed'],
                'paid_invoice_ids' => $result['paid_invoice_ids'],
            ],
        ], $result['replayed'] ? 200 : 201);

        if (! $result['replayed']) {
            $response->header('Location', route('billing.api.payments.show', ['payment' => $result['payment']->id]));
        }

        return $response;
    }

    public function allocate(
        AllocatePaymentRequest $request,
        string $payment,
        PaymentQuery $payments,
        AllocatePayment $allocatePayment,
    ): JsonResponse {
        $organizationId = (string) $request->attributes->get('organization_id');
        $userId = (int) $request->user()->id;
        abort_unless($this->gate->allows($userId, $organizationId, 'billing.payment.create'), 403);

        $existing = $payments->findById($organizationId, $payment);
        abort_if($existing === null, 404);

        $updated = $allocatePayment->handle(
            organizationId: $organizationId,
            paymentId: $existing->id,
            allocations: $request->resolvedAllocations($existing->currency),
            actorUserId: $userId,
            correlationId: $request->header('X-Correlation-Id'),
        );

        return response()->json([
            'data' => (new PaymentResource($updated))->resolve($request),
        ]);
    }

    /** @return Builder<BillingPayment> */
    private function filteredQuery(Request $request, string $organizationId): Builder
    {
        $query = BillingPayment::query()
            ->where('organization_id', $organizationId)
            ->with(['method', 'allocations.invoice']);

        if (is_string($request->query('customer_id')) && $request->query('customer_id') !== '') {
            $query->where('customer_id', $request->query('customer_id'));
        }
        if (is_string($request->query('method_code')) && $request->query('method_code') !== '') {
            $query->where('method_code', $request->query('method_code'));
        }
        if ($request->boolean('unallocated_only')) {
            $query->where('unallocated_amount', '>', 0);
        }

        return $query;
    }
}
