<?php

declare(strict_types=1);

namespace Afree\Purchase\Contracts\Services;

use Afree\Purchase\Contracts\Dto\SupplierRecord;

interface SupplierQuery
{
    public function findById(string $organizationId, string $supplierId): ?SupplierRecord;

    /**
     * @return list<SupplierRecord>
     */
    public function search(string $organizationId, ?string $query = null, bool $includeArchived = false): array;
}
