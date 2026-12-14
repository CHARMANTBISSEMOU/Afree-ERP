<?php

declare(strict_types=1);

namespace Afree\Billing\Contracts\Services;

use Afree\Billing\Contracts\Dto\InvoiceData;

interface InvoiceIssuer
{
    public function issueFromDeliveredOrder(
        string $organizationId,
        string $orderId,
        string $correlationId,
    ): InvoiceData;
}
