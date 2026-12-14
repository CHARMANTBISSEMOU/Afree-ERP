<?php

declare(strict_types=1);

namespace Afree\Sales\Contracts\Services;

use Afree\Sales\Contracts\Dto\OrderData;
use Afree\Sales\Contracts\Exceptions\SalesException;

interface OrderQuery
{
    /** @throws SalesException sales.not_found (y compris pour une autre entreprise) */
    public function find(string $organizationId, string $id): OrderData;
}
