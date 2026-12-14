<?php

declare(strict_types=1);

namespace Afree\Sales\Contracts\Events;

final class OrderDelivered extends SalesEvent
{
    public function __construct(
        string $organizationId,
        string $correlationId,
        public readonly string $orderId,
        public readonly string $customerId,
        public readonly string $deliveryNoteId,
        public readonly bool $complete,
        public readonly ?string $currency = null,
        /** @var list<\Afree\Sales\Contracts\Dto\DeliveredLine> */
        public readonly array $lines = [],
    ) {
        parent::__construct($organizationId, $correlationId);
    }
}
