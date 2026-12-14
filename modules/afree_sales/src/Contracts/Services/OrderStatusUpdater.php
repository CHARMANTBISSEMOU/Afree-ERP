<?php

declare(strict_types=1);

namespace Afree\Sales\Contracts\Services;

use Afree\Sales\Contracts\Dto\BillingStatus;
use Afree\Sales\Contracts\Exceptions\SalesException;

/** Utilisé par la Facturation : ne change jamais le cycle logistique. */
interface OrderStatusUpdater
{
    /**
     * Idempotent : redemander l'état courant ne fait rien.
     *
     * @throws SalesException sales.not_found ou sales.conflict
     */
    public function updateBillingStatus(string $organizationId, string $orderId, BillingStatus $status): void;
}
