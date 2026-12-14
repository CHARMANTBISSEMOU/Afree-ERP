<?php

declare(strict_types=1);

namespace Afree\Purchase\Contracts\Services;

use Afree\Purchase\Contracts\Dto\ProductRecord;

interface ProductQuery
{
    public function findById(string , string ): ?ProductRecord;

    /**
     * @return list<ProductRecord>
     */
    public function search(string , ?string  = null): array;
}