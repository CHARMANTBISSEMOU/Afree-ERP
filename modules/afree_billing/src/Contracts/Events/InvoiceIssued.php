<?php

declare(strict_types=1);

namespace Afree\Billing\Contracts\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Support\Str;

final class InvoiceIssued implements ShouldDispatchAfterCommit
{
    public const VERSION = 1;

    public readonly string $eventId;

    public readonly string $occurredAt;

    public function __construct(
        public readonly string $organizationId,
        public readonly string $correlationId,
        public readonly string $invoiceId,
        public readonly string $invoiceNumber,
        public readonly string $orderId,
        public readonly string $customerId,
        public readonly string $currency,
        public readonly string $totalAmount,
    ) {
        $this->eventId = (string) Str::uuid7();
        $this->occurredAt = now()->toIso8601ZuluString('microsecond');
    }
}
