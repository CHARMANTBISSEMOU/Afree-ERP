<?php

declare(strict_types=1);

namespace Afree\Billing\Application\Ports;

use Afree\Billing\Contracts\Dto\InvoiceData;
use Afree\Partners\Contracts\Dto\CustomerSummary;
use Afree\Sales\Contracts\Dto\OrderData;

interface InvoiceWriter
{
    /**
     * @return array{invoice: InvoiceData, created: bool}
     */
    public function createFromOrder(
        OrderData $order,
        CustomerSummary $customer,
    ): array;
}
