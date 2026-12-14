<?php

declare(strict_types=1);

namespace Afree\Purchase\Contracts\Services;

use Afree\Purchase\Contracts\Dto\ProductRecord;

interface ProductQuery
{
    public function findById(string $organizationId, string $productId): ?ProductRecord;

    /**
     * @return list<ProductRecord>
     */
    public function search(string $organizationId, ?string $query = null): array;
}
