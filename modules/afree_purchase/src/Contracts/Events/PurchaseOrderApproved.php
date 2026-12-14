<?php

declare(strict_types=1);

namespace Afree\Purchase\Contracts\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

final readonly class PurchaseOrderApproved implements ShouldDispatchAfterCommit
{
    public function __construct(public string $organizationId, public string $orderId, public string $reference, public int $actorId) {}
}
