<?php

declare(strict_types=1);

namespace Afree\Billing\Http\Controllers\Api;

use Afree\Billing\Application\Payment\AllocatePayment;
use Afree\Billing\Application\Payment\RecordPayment;
use Afree\Billing\Application\Payment\RecordPaymentInput;
use Afree\Billing\Contracts\Services\PaymentQuery;
use Afree\Billing\Http\Requests\AllocatePaymentRequest;
use Afree\Billing\Http\Requests\StorePaymentRequest;
use Afree\Billing\Http\Resources\PaymentResource;
use Afree\Billing\Infrastructure\Models\BillingPayment;
use Afree\Billing\Infrastructure\Repositories\EloquentPaymentQuery;
use Afree\Billing\Security\BillingGate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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

        $limit = min(100, max(1, (int) $request->query('limit', 50)));
        $payments = $query
            ->orderByDesc('payment_date')
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get()
            ->map(fn (BillingPayment $payment): array => PaymentResource::make($this->paymentQuery->toSummary($payment)))
            ->values()
            ->all();

        return response()->json(['data' => $payments]);
    }

    public function show(Request $request, string $payment, PaymentQuery $payments): JsonResponse
    {
        $organizationId = (string) $request->attributes->get('organization_id');
        abort_unless($this->gate->allows((int) $request->user()->id, $organizationId, 'billing.payment.read'), 403);

        $summary = $payments->findById($organizationId, $payment);
        abort_if($summary === null, 404);

        return response()->json(['data' => PaymentResource::make($summary)]);
    }

    public function store(StorePaymentRequest $request, RecordPayment $recordPayment): JsonResponse
    {
        $organizationId = (string) $request->attributes->get('organization_id');
        $userId = (int) $request->user()->id;
        abort_unless($this->gate->allows($userId, $organizationId, 'billing.payment.create'), 403);

        $result = $recordPayment->handle(new RecordPaymentInput(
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
        ));

        return response()->json([
            'data' => PaymentResource::make($result->payment),
            'meta' => [
                'replayed' => $result->replayed,
                'paid_invoice_ids' => $result->paidInvoiceIds,
            ],
        ], $result->replayed ? 200 : 201);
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
            'data' => PaymentResource::make($updated),
        ]);
    }
}
