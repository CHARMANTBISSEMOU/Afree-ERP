<?php

declare(strict_types=1);

namespace Afree\Billing\Contracts\Dto;

/**
 * Instantané immuable d'un encaissement client.
 * Tous les montants sont exprimés en unités mineures exactes (entier).
 */
final readonly class PaymentSummary
{
    /**
     * @param  list<PaymentAllocationSummary>  $allocations
     */
    public function __construct(
        public string $id,
        public string $organizationId,
        public string $customerId,
        public string $customerName,
        public ?string $customerReference,
        public string $paymentDate,
        public string $methodCode,
        public string $methodLabel,
        public int $amount,
        public int $allocatedAmount,
        public int $unallocatedAmount,
        public string $currency,
        public ?string $reference,
        public string $idempotencyKey,
        public string $recordedAt,
        public array $allocations = [],
    ) {}
}
