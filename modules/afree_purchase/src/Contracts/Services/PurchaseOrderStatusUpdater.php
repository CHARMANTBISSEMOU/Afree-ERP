<?php

declare(strict_types=1);

namespace Afree\Purchase\Contracts\Services;

use Afree\Purchase\Contracts\Dto\PurchaseOrderSummary;

/** Transitions métier autorisées, sans setter générique permettant de contourner le workflow. */
interface PurchaseOrderStatusUpdater
{
    public function submit(string $organizationId, string $orderId, int $actorId, ?string $reason = null): PurchaseOrderSummary;

    public function approve(string $organizationId, string $orderId, int $actorId, ?string $reason = null): PurchaseOrderSummary;

    public function cancel(string $organizationId, string $orderId, int $actorId, ?string $reason = null): PurchaseOrderSummary;
}
