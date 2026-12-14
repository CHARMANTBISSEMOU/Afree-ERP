<?php

declare(strict_types=1);

namespace Afree\Purchase\Contracts\Services;

use Afree\Purchase\Contracts\Dto\PurchaseOrderSummary;

/**
 * Contrat de lecture des commandes fournisseurs, strictement isolé par organisation.
 */
interface PurchaseOrderQuery
{
    public function findById(string $organizationId, string $orderId): ?PurchaseOrderSummary;
}
