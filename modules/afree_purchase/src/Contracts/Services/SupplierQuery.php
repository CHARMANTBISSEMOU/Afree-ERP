<?php

declare(strict_types=1);

namespace Afree\Purchase\Contracts\Services;

use Afree\Purchase\Contracts\Dto\SupplierRecord;

interface SupplierQuery
{
    public function findById(string , string ): ?SupplierRecord;

    /**
     * @return list<SupplierRecord>
     */
    public function search(string , ?string  = null, bool  = false): array;
}