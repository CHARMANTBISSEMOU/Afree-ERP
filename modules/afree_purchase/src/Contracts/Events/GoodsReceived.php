<?php

declare(strict_types=1);

namespace Afree\Purchase\Contracts\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

final readonly class GoodsReceived implements ShouldDispatchAfterCommit
{
    public function __construct(public string $organizationId, public string $orderId, public string $receiptId, public string $reference, public int $actorId) {}
}
