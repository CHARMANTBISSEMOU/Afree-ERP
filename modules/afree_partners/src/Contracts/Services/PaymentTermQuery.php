<?php

declare(strict_types=1);

namespace Afree\Partners\Contracts\Services;

use Afree\Partners\Contracts\Dto\PaymentTermSummary;

interface PaymentTermQuery
{
    public function findById(string $organizationId, string $id): ?PaymentTermSummary;

    /** @return list<PaymentTermSummary> */
    public function listActive(string $organizationId): array;
}
