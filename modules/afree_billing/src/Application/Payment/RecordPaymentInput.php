<?php

declare(strict_types=1);

namespace Afree\Billing\Application\Payment;

final readonly class RecordPaymentInput
{
    /**
     * @param  list<array{invoice_id: string, amount: int}>  $allocations
     */
    public function __construct(
        public string $organizationId,
        public string $customerId,
        public string $paymentDate,
        public string $methodCode,
        public int $amount,
        public string $currency,
        public ?string $reference,
        public string $idempotencyKey,
        public ?string $notes = null,
        public ?int $actorUserId = null,
        public ?string $correlationId = null,
        public array $allocations = [],
    ) {}
}
