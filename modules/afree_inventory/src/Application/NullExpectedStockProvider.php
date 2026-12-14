<?php

declare(strict_types=1);

namespace Afree\Inventory\Application;

use Afree\Inventory\Contracts\Services\ExpectedStockProvider;

final class NullExpectedStockProvider implements ExpectedStockProvider
{
    public function expectedQuantitiesByProduct(string $organizationId, array $productIds, ?string $warehouseId = null): array
    {
        return [];
    }
}
