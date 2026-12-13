<?php

declare(strict_types=1);

namespace Afree\Billing\Infrastructure\Repositories;

use Afree\Billing\Contracts\Dto\PaymentAllocationSummary;
use Afree\Billing\Contracts\Dto\PaymentSummary;
use Afree\Billing\Contracts\Services\PaymentQuery;
use Afree\Billing\Domain\Payment\PaymentMethodCode;
use Afree\Billing\Infrastructure\Models\BillingPayment;
use Afree\Billing\Infrastructure\Models\BillingPaymentAllocation;
use Illuminate\Support\Facades\DB;

final class EloquentPaymentQuery implements PaymentQuery
{
    public function findById(string $organizationId, string $paymentId): ?PaymentSummary
    {
        $payment = BillingPayment::query()
            ->where('organization_id', $organizationId)
            ->where('id', $paymentId)
            ->with(['method', 'allocations.invoice'])
            ->first();

        return $payment !== null ? $this->toSummary($payment) : null;
    }

    public function findByIdempotencyKey(string $organizationId, string $idempotencyKey): ?PaymentSummary
    {
        $payment = BillingPayment::query()
            ->where('organization_id', $organizationId)
            ->where('idempotency_key', $idempotencyKey)
            ->with(['method', 'allocations.invoice'])
            ->first();

        return $payment !== null ? $this->toSummary($payment) : null;
    }

    /** @return list<PaymentSummary> */
    public function listForInvoice(string $organizationId, string $invoiceId): array
    {
        $payments = BillingPayment::query()
            ->where('organization_id', $organizationId)
            ->whereHas('allocations', static function ($query) use ($organizationId, $invoiceId): void {
                $query->where('organization_id', $organizationId)
                    ->where('invoice_id', $invoiceId);
            })
            ->with(['method', 'allocations.invoice'])
            ->orderByDesc('payment_date')
            ->orderByDesc('created_at')
            ->get();

        return $payments->map(fn (BillingPayment $p): PaymentSummary => $this->toSummary($p))->values()->all();
    }

    /** @return list<PaymentSummary> */
    public function listForCustomer(string $organizationId, string $customerId, int $limit = 50): array
    {
        $payments = BillingPayment::query()
            ->where('organization_id', $organizationId)
            ->where('customer_id', $customerId)
            ->with(['method', 'allocations.invoice'])
            ->orderByDesc('payment_date')
            ->orderByDesc('created_at')
            ->limit(max(1, $limit))
            ->get();

        return $payments->map(fn (BillingPayment $p): PaymentSummary => $this->toSummary($p))->values()->all();
    }

    public function totalPaidForInvoice(string $organizationId, string $invoiceId): int
    {
        return (int) DB::table('billing_payment_allocations')
            ->where('organization_id', $organizationId)
            ->where('invoice_id', $invoiceId)
            ->sum('amount');
    }

    public function toSummary(BillingPayment $payment): PaymentSummary
    {
        $methodCode = (string) $payment->method_code;
        $methodLabel = $payment->method?->label
            ?? PaymentMethodCode::tryFrom($methodCode)?->label()
            ?? $methodCode;

        $allocations = $payment->allocations
            ->map(static function (BillingPaymentAllocation $allocation): PaymentAllocationSummary {
                return new PaymentAllocationSummary(
                    allocationId: (string) $allocation->id,
                    paymentId: (string) $allocation->payment_id,
                    invoiceId: (string) $allocation->invoice_id,
                    invoiceNumber: (string) ($allocation->invoice?->invoice_number ?? $allocation->invoice_id),
                    amount: (int) $allocation->amount,
                    allocatedAt: $allocation->allocated_at?->utc()->toIso8601ZuluString('microsecond') ?? '',
                );
            })
            ->values()
            ->all();

        return new PaymentSummary(
            id: (string) $payment->id,
            organizationId: (string) $payment->organization_id,
            customerId: (string) $payment->customer_id,
            customerName: (string) $payment->customer_name,
            customerReference: $payment->customer_reference,
            paymentDate: $payment->payment_date?->format('Y-m-d') ?? (string) $payment->getRawOriginal('payment_date'),
            methodCode: $methodCode,
            methodLabel: (string) $methodLabel,
            amount: (int) $payment->amount,
            allocatedAmount: (int) $payment->allocated_amount,
            unallocatedAmount: (int) $payment->unallocated_amount,
            currency: (string) $payment->currency,
            reference: $payment->reference,
            idempotencyKey: (string) $payment->idempotency_key,
            recordedAt: $payment->created_at?->utc()->toIso8601ZuluString('microsecond') ?? '',
            allocations: $allocations,
        );
    }
}
