<?php

declare(strict_types=1);

namespace Afree\Billing\Http\Controllers\Api;

use Afree\Billing\Application\Payment\AllocatePayment;
use Afree\Billing\Application\Payment\RecordPayment;
use Afree\Billing\Contracts\Dto\PaymentAllocationSummary;
use Afree\Billing\Contracts\Dto\PaymentSummary;
use Afree\Billing\Contracts\Services\PaymentQuery;
use Afree\Billing\Domain\Money;
use Afree\Billing\Http\Requests\AllocatePaymentRequest;
use Afree\Billing\Http\Requests\StorePaymentRequest;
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
            ->map(fn (BillingPayment $p): array => $this->serialize($this->paymentQuery->toSummary($p)))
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

        return response()->json(['data' => $this->serialize($summary)]);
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

        return response()->json([
            'data' => $this->serialize($result['payment']),
            'meta' => [
                'replayed' => $result['replayed'],
                'paid_invoice_ids' => $result['paid_invoice_ids'],
            ],
        ], $result['replayed'] ? 200 : 201);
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
            'data' => $this->serialize($updated),
        ]);
    }

    /** @return array<string, mixed> */
    private function serialize(PaymentSummary $payment): array
    {
        return [
            'id' => $payment->id,
            'organization_id' => $payment->organizationId,
            'customer_id' => $payment->customerId,
            'customer_name' => $payment->customerName,
            'customer_reference' => $payment->customerReference,
            'payment_date' => $payment->paymentDate,
            'method_code' => $payment->methodCode,
            'method_label' => $payment->methodLabel,
            'amount' => $payment->amount,
            'amount_formatted' => Money::format($payment->amount, $payment->currency),
            'allocated_amount' => $payment->allocatedAmount,
            'allocated_formatted' => Money::format($payment->allocatedAmount, $payment->currency),
            'unallocated_amount' => $payment->unallocatedAmount,
            'unallocated_formatted' => Money::format($payment->unallocatedAmount, $payment->currency),
            'currency' => $payment->currency,
            'reference' => $payment->reference,
            'idempotency_key' => $payment->idempotencyKey,
            'recorded_at' => $payment->recordedAt,
            'allocations' => array_map(
                static fn (PaymentAllocationSummary $a): array => [
                    'id' => $a->allocationId,
                    'invoice_id' => $a->invoiceId,
                    'invoice_number' => $a->invoiceNumber,
                    'amount' => $a->amount,
                    'allocated_at' => $a->allocatedAt,
                ],
                $payment->allocations,
            ),
        ];
    }
}
