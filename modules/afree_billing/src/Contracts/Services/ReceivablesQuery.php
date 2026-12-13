<?php

declare(strict_types=1);

namespace Afree\Billing\Contracts\Services;

use Afree\Billing\Contracts\Dto\CustomerReceivablesTotals;
use Afree\Billing\Contracts\Dto\ReceivableSummary;

/**
 * Contrat public de lecture des impayés et échéances clients.
 * Chaque appel est strictement isolé à une organisation.
 */
interface ReceivablesQuery
{
    /** @return list<ReceivableSummary> */
    public function listOpenReceivables(
        string $organizationId,
        ?string $customerId = null,
        ?string $asOfDate = null,
        int $limit = 100,
    ): array;

    /** @return list<ReceivableSummary> */
    public function listOverdue(
        string $organizationId,
        ?string $asOfDate = null,
        int $limit = 100,
    ): array;

    public function customerTotals(
        string $organizationId,
        string $customerId,
        string $currency = 'XAF',
        ?string $asOfDate = null,
    ): CustomerReceivablesTotals;

    public function organizationOutstandingTotal(string $organizationId, string $currency = 'XAF'): int;
}
