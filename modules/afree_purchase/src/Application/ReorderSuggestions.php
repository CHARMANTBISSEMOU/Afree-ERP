<?php

declare(strict_types=1);

namespace Afree\Purchase\Application;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Inventory\Contracts\Events\StockLevelLow;
use Afree\Inventory\Contracts\Services\StockQuery;
use Afree\Purchase\Domain\PurchaseDomainException;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final readonly class ReorderSuggestions
{
    public function __construct(private Container $container, private ModuleLifecycle $modules) {}

    public function record(StockLevelLow $event): void
    {
        if (! Schema::hasTable('purchase_reorder_candidates')) {
            return;
        }

        DB::table('purchase_reorder_candidates')->insertOrIgnore([
            'organization_id' => $event->organizationId,
            'warehouse_id' => $event->warehouseId,
            'product_id' => $event->productId,
        ]);
    }

    public function forOrganization(string $org, ?string $warehouseId): array
    {
        $warehouseId = $warehouseId === null ? null : strtolower($warehouseId);
        if (! $this->container->bound(StockQuery::class)
            || ! in_array('afree_inventory', $this->modules->activeModuleIds($org), true)) {
            throw new PurchaseDomainException('purchase.stock_unavailable', 'Le module Stocks est indisponible pour cette organisation.', 503);
        }

        $stock = $this->container->make(StockQuery::class);
        $warehouses = collect($stock->listWarehouses($org))->keyBy('id');
        if ($warehouseId !== null && ! $warehouses->has($warehouseId)) {
            throw new PurchaseDomainException('purchase.warehouse_not_found', 'Entrepôt actif introuvable dans cette organisation.', 404);
        }

        $candidates = DB::table('purchase_reorder_candidates')
            ->where('organization_id', $org)
            ->whereIn('warehouse_id', $warehouseId === null ? $warehouses->keys()->all() : [$warehouseId])
            ->orderBy('warehouse_id')->orderBy('product_id')->cursor();

        $suggestions = [];
        foreach ($candidates as $candidate) {
            $availability = $stock->getAvailability($org, $candidate->product_id, $candidate->warehouse_id);
            $level = $availability?->warehouses[0] ?? null;
            if ($availability === null || $availability->archived || $level === null || ! $level->lowStock
                || $level->alertThreshold === null || $availability->unitCode === '—') {
                continue;
            }

            $quantity = bcsub($level->alertThreshold, $level->availableQuantity, 3);
            if (bccomp($quantity, '0', 3) <= 0) {
                continue;
            }

            $suggestions[] = [
                'product_id' => $availability->productId,
                'sku' => $availability->sku,
                'product_name' => $availability->productName,
                'unit_code' => $availability->unitCode,
                'warehouse_id' => $level->warehouseId,
                'warehouse_name' => $level->warehouseName,
                'available_quantity' => $level->availableQuantity,
                'alert_threshold' => $level->alertThreshold,
                'suggested_quantity' => $quantity,
            ];
        }

        return ['data' => $suggestions, 'warehouses' => $warehouses->values()->all()];
    }
}
