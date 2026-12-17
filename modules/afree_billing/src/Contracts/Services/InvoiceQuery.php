<?php

declare(strict_types=1);

namespace Afree\Billing\Contracts\Services;

use Afree\Billing\Contracts\Dto\InvoiceSummary;

/** Public, organization-scoped read contract for invoices. */
interface InvoiceQuery
{
    public function findById(string $organizationId, string $invoiceId): ?InvoiceSummary;

    public function findByDelivery(string $organizationId, string $deliveryId): ?InvoiceSummary;

    /** @return list<InvoiceSummary> */
    public function listForCustomer(string $organizationId, string $customerId, int $limit = 100): array;

    public function countForCustomer(string $organizationId, string $customerId): int;
}
