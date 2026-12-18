<?php

declare(strict_types=1);

namespace Afree\Catalog\Contracts\Services;

use Afree\Catalog\Contracts\Dto\ProductSummary;

/** The exact stored value is significant, including any leading zeros. */
interface BarcodeProductQuery
{
    public function findActiveByBarcode(string $organizationId, string $barcode): ?ProductSummary;
}
