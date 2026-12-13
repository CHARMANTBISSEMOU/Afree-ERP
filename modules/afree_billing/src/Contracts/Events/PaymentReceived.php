<?php

declare(strict_types=1);

namespace Afree\Billing\Contracts\Events;

use Afree\Billing\Contracts\Dto\PaymentAllocationSummary;

final class PaymentReceived extends BillingEvent
{
    /**
     * @param  list<PaymentAllocationSummary>  $allocations
     */
    public function __construct(
        string $organizationId,
        string $correlationId,
        public readonly string $paymentId,
        public readonly string $customerId,
        public readonly int $amount,
        public readonly int $allocatedAmount,
        public readonly int $unallocatedAmount,
        public readonly string $currency,
        public readonly string $methodCode,
        public readonly string $paymentDate,
        public readonly ?string $reference,
        public readonly string $idempotencyKey,
        public readonly array $allocations = [],
    ) {
        parent::__construct($organizationId, $correlationId);
    }

    public function name(): string
    {
        return 'billing.payment.received';
    }

    /** @return array<string, mixed> */
    protected function payload(): array
    {
        return [
            'paymentId' => $this->paymentId,
            'customerId' => $this->customerId,
            'amount' => $this->amount,
            'allocatedAmount' => $this->allocatedAmount,
            'unallocatedAmount' => $this->unallocatedAmount,
            'currency' => $this->currency,
            'methodCode' => $this->methodCode,
            'paymentDate' => $this->paymentDate,
            'reference' => $this->reference,
            'idempotencyKey' => $this->idempotencyKey,
            'allocations' => array_map(
                static fn (PaymentAllocationSummary $a): array => $a->toArray(),
                $this->allocations,
            ),
        ];
    }
}
