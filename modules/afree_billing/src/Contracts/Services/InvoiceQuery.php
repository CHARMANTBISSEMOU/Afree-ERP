<?php

declare(strict_types=1);

namespace Afree\Billing\Contracts\Services;

<<<<<<< HEAD
use Afree\Billing\Contracts\Dto\InvoiceData;

interface InvoiceQuery
{
    public function find(string $organizationId, string $invoiceId): ?InvoiceData;

    public function findForOrder(string $organizationId, string $orderId): ?InvoiceData;
=======
use Afree\Billing\Contracts\Dto\InvoiceSummary;

/** Public, organization-scoped read contract for invoices. */
interface InvoiceQuery
{
    public function findById(string $organizationId, string $invoiceId): ?InvoiceSummary;

    /** @return list<InvoiceSummary> */
    public function listForCustomer(string $organizationId, string $customerId, int $limit = 100): array;
>>>>>>> 5b4d59a1336b11dae321c67a2854f5cb608df896
}
