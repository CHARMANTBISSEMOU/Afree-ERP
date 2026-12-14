<?php

declare(strict_types=1);

namespace Afree\Sales\Contracts\Events;

final class OrderValidated extends SalesEvent
{
    public function __construct(
        string $organizationId,
        string $correlationId,
        public readonly string $orderId,
        public readonly string $customerId,
    ) {
        parent::__construct($organizationId, $correlationId);
    }
}
