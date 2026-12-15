<?php

declare(strict_types=1);

namespace Afree\Billing\Http\Resources;

use Afree\Billing\Contracts\Dto\PaymentAllocationSummary;
use Afree\Billing\Contracts\Dto\PaymentSummary;
use Afree\Billing\Domain\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property-read PaymentSummary $resource */
final class PaymentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $payment = $this->resource;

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
            'amount_decimal' => Money::toDecimalString($payment->amount, $payment->currency),
            'amount_formatted' => Money::format($payment->amount, $payment->currency),
            'allocated_amount' => $payment->allocatedAmount,
            'allocated_formatted' => Money::format($payment->allocatedAmount, $payment->currency),
            'unallocated_amount' => $payment->unallocatedAmount,
            'unallocated' => Money::toDecimalString($payment->unallocatedAmount, $payment->currency),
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
