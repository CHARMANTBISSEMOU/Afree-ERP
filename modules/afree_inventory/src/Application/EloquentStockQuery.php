<?php

declare(strict_types=1);

namespace Afree\Inventory\Application;

use Afree\Catalog\Contracts\Services\ProductQuery;
use Afree\Catalog\Contracts\Services\UnitQuery;
use Afree\Inventory\Contracts\Dto\StockAvailability;
use Afree\Inventory\Contracts\Dto\WarehouseStockLevel;
use Afree\Inventory\Contracts\Dto\WarehouseSummary;
use Afree\Inventory\Contracts\Services\ExpectedStockProvider;
use Afree\Inventory\Contracts\Services\StockQuery;
use Afree\Inventory\Domain\Quantity;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class EloquentStockQuery implements StockQuery
{
    public function __construct(
        private readonly ProductQuery $products,
        private readonly UnitQuery $units,
        private readonly WarehouseService $warehouses,
        private readonly ExpectedStockProvider $expectedStock,
    ) {}

    public function getAvailability(string $organizationId, string $productId, ?string $warehouseId = null): ?StockAvailability
    {
        if (!Str::isUuid($organizationId) || !Str::isUuid($productId)) {
            return null;
        }
        if ($warehouseId !== null && !Str::isUuid($warehouseId)) {
            return null;
        }

        $product = $this->products->findHistorical($organizationId, $productId);
        if ($product === null || !$product->isStockable()) {
            return null;
        }

        if ($warehouseId !== null && $this->warehouses->find($organizationId, $warehouseId) === null) {
            return null;
        }

        $unit = $this->units->findUnit($organizationId, $product->unitId);

        $query = DB::table('inventory_stock_levels as l')
            ->join('inventory_warehouses as w', function ($join): void {
                $join->on('w.id', '=', 'l.warehouse_id')
                    ->on('w.organization_id', '=', 'l.organization_id');
            })
            ->where('l.organization_id', $organizationId)
            ->where('l.product_id', $productId)
            ->select([
                'l.warehouse_id',
                'l.physical_qty',
                'l.reserved_qty',
                'l.alert_threshold',
                'w.code as warehouse_code',
                'w.name as warehouse_name',
            ]);

        if ($warehouseId !== null) {
            $query->where('l.warehouse_id', $warehouseId);
        }

        $rows = $query
            ->orderByDesc('w.is_default')
            ->orderBy('w.selection_priority')
            ->orderBy('w.code')
            ->get();

        $expectedMap = $this->expectedStock->expectedQuantitiesByProduct($organizationId, [$productId], $warehouseId);
        $expectedRaw = $expectedMap[$productId] ?? null;
        $expectedStr = $expectedRaw !== null ? Quantity::fromDatabase($expectedRaw)->toDatabase() : null;

        $totalPhysical = Quantity::zero();
        $totalReserved = Quantity::zero();
        $anyLowStock = false;
        $warehouseLevels = [];

        foreach ($rows as $row) {
            $physical = Quantity::fromDatabase($row->physical_qty);
            $reserved = Quantity::fromDatabase($row->reserved_qty);
            $available = $physical->availableAfterReserving($reserved);
            $threshold = $row->alert_threshold !== null ? Quantity::fromDatabase($row->alert_threshold) : null;
            $lowStock = $threshold !== null && $available->isLessThanOrEqual($threshold);

            $totalPhysical = $totalPhysical->add($physical);
            $totalReserved = $totalReserved->add($reserved);
            if ($lowStock) {
                $anyLowStock = true;
            }

            $warehouseLevels[] = new WarehouseStockLevel(
                warehouseId: $row->warehouse_id,
                warehouseCode: $row->warehouse_code,
                warehouseName: $row->warehouse_name,
                productId: $productId,
                physicalQuantity: $physical->toDatabase(),
                reservedQuantity: $reserved->toDatabase(),
                availableQuantity: $available->toDatabase(),
                expectedQuantity: $warehouseId !== null ? $expectedStr : null,
                alertThreshold: $threshold?->toDatabase(),
                lowStock: $lowStock,
            );
        }

        $totalAvailable = $totalPhysical->availableAfterReserving($totalReserved);

        return new StockAvailability(
            organizationId: $organizationId,
            productId: $productId,
            sku: $product->sku,
            productName: $product->name,
            unitCode: $unit?->code ?? '—',
            archived: $product->archived,
            totalPhysical: $totalPhysical->toDatabase(),
            totalReserved: $totalReserved->toDatabase(),
            totalAvailable: $totalAvailable->toDatabase(),
            totalExpected: $expectedStr,
            lowStock: $anyLowStock,
            warehouses: $warehouseLevels,
        );
    }

    public function getWarehouseLevel(string $organizationId, string $productId, string $warehouseId): ?WarehouseStockLevel
    {
        if (!Str::isUuid($organizationId) || !Str::isUuid($productId) || !Str::isUuid($warehouseId)) {
            return null;
        }

        $product = $this->products->findHistorical($organizationId, $productId);
        if ($product === null || !$product->isStockable()) {
            return null;
        }

        $warehouse = $this->warehouses->find($organizationId, $warehouseId);
        if ($warehouse === null) {
            return null;
        }

        $row = DB::table('inventory_stock_levels')
            ->where('organization_id', $organizationId)
            ->where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->first();

        $physical = Quantity::fromDatabase($row?->physical_qty);
        $reserved = Quantity::fromDatabase($row?->reserved_qty);
        $available = $physical->availableAfterReserving($reserved);
        $threshold = $row?->alert_threshold !== null ? Quantity::fromDatabase($row->alert_threshold) : null;
        $lowStock = $threshold !== null && $available->isLessThanOrEqual($threshold);

        $expectedMap = $this->expectedStock->expectedQuantitiesByProduct($organizationId, [$productId], $warehouseId);
        $expectedRaw = $expectedMap[$productId] ?? null;

        return new WarehouseStockLevel(
            warehouseId: $warehouse->id,
            warehouseCode: $warehouse->code,
            warehouseName: $warehouse->name,
            productId: $productId,
            physicalQuantity: $physical->toDatabase(),
            reservedQuantity: $reserved->toDatabase(),
            availableQuantity: $available->toDatabase(),
            expectedQuantity: $expectedRaw !== null ? Quantity::fromDatabase($expectedRaw)->toDatabase() : null,
            alertThreshold: $threshold?->toDatabase(),
            lowStock: $lowStock,
        );
    }

    public function isAvailable(string $organizationId, string $productId, string $quantity, ?string $warehouseId = null): bool
    {
        if (!Str::isUuid($organizationId) || !Str::isUuid($productId)) {
            return false;
        }
        if ($warehouseId !== null && !Str::isUuid($warehouseId)) {
            return false;
        }

        $product = $this->products->findActive($organizationId, $productId);
        if ($product === null || !$product->isStockable()) {
            return false;
        }

        $unit = $this->units->findUnit($organizationId, $product->unitId);
        $requested = Quantity::parse($quantity, Quantity::allowedDecimalsForUnit($unit));

        $query = DB::table('inventory_stock_levels as l')
            ->join('inventory_warehouses as w', function ($join): void {
                $join->on('w.id', '=', 'l.warehouse_id')
                    ->on('w.organization_id', '=', 'l.organization_id');
            })
            ->where('l.organization_id', $organizationId)
            ->where('l.product_id', $productId)
            ->where('w.status', 'active');

        if ($warehouseId !== null) {
            $query->where('l.warehouse_id', $warehouseId);
        }

        $rows = $query->select(['l.physical_qty', 'l.reserved_qty'])->get();
        $totalAvailable = Quantity::zero();
        foreach ($rows as $row) {
            $available = Quantity::fromDatabase($row->physical_qty)
                ->availableAfterReserving(Quantity::fromDatabase($row->reserved_qty));
            $totalAvailable = $totalAvailable->add($available);
        }

        return $requested->isLessThanOrEqual($totalAvailable);
    }

    public function listWarehouses(string $organizationId, bool $activeOnly = true): array
    {
        if (!Str::isUuid($organizationId)) {
            return [];
        }

        return $this->warehouses->list($organizationId, $activeOnly);
    }

    public function resolveDefaultWarehouse(string $organizationId): ?WarehouseSummary
    {
        return $this->warehouses->resolveDefault($organizationId);
    }
}
