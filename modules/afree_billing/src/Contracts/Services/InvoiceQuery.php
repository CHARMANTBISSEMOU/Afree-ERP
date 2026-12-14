<?php

declare(strict_types=1);

namespace Afree\Billing\Contracts\Services;

use Afree\Billing\Contracts\Dto\InvoiceData;

interface InvoiceQuery
{
    public function find(string $organizationId, string $invoiceId): ?InvoiceData;

    public function findForOrder(string $organizationId, string $orderId): ?InvoiceData;
}
