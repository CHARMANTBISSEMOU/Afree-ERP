<?php

declare(strict_types=1);

namespace Afree\Inventory\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class StockLevelResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var array<string, mixed> $item */
        $item = (array) $this->resource;

        return [
            'id' => $item['id'],
            'product_id' => $item['product_id'],
            'sku' => $item['sku'],
            'product_name' => $item['product_name'],
            'product_type' => $item['product_type'],
            'archived' => (bool) $item['archived'],
            'unit_code' => $item['unit_code'],
            'warehouse_id' => $item['warehouse_id'],
            'warehouse_code' => $item['warehouse_code'],
            'warehouse_name' => $item['warehouse_name'],
            'warehouse_status' => $item['warehouse_status'],
            'warehouse_is_default' => (bool) $item['warehouse_is_default'],
            'physical_quantity' => $item['physical_quantity'],
            'reserved_quantity' => $item['reserved_quantity'],
            'available_quantity' => $item['available_quantity'],
            'expected_quantity' => $item['expected_quantity'],
            'forecast_quantity' => $item['forecast_quantity'] ?? null,
            'forecast_includes_expected' => (bool) ($item['forecast_includes_expected'] ?? false),
            'coverage_days' => $item['coverage_days'] ?? null,
            'alert_threshold' => $item['alert_threshold'],
            'low_stock' => (bool) $item['low_stock'],
            'updated_at' => $item['updated_at'],
        ];
    }
}
