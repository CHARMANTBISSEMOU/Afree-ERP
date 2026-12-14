<?php

declare(strict_types=1);

namespace Afree\Inventory\Database\Factories;

use Illuminate\Support\Str;

final class StockLevelFactory
{
    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    public static function sample(
        string $organizationId,
        string $productId,
        string $warehouseId,
        array $overrides = [],
    ): array {
        $now = now();

        return $overrides + [
            'id' => (string) Str::uuid(),
            'organization_id' => $organizationId,
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'physical_qty' => '0.000',
            'reserved_qty' => '0.000',
            'alert_threshold' => null,
            'product_archived' => false,
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }
}
