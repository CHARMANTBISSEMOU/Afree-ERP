<?php

declare(strict_types=1);

namespace Afree\Inventory\Infrastructure\Repositories;

use Afree\Inventory\Domain\InventoryDomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class StockLevelStore
{
    /**
     * Crée de manière atomique et verrouille dans un ordre déterministe (warehouse_id, product_id)
     * les lignes de niveau de stock demandées. Doit être appelé dans une transaction DB.
     *
     * @param list<array{product_id: string, warehouse_id: string}> $pairs
     * @return Collection<string, object> Indexé par "{warehouse_id}:{product_id}"
     */
    public function lockOrCreate(string $organizationId, array $pairs, bool $requireActiveWarehouse = true): Collection
    {
        if ($pairs === []) {
            return collect();
        }

        $normalized = [];
        foreach ($pairs as $pair) {
            $warehouseId = $pair['warehouse_id'];
            $productId = $pair['product_id'];
            $normalized[$warehouseId.':'.$productId] = [
                'warehouse_id' => $warehouseId,
                'product_id' => $productId,
            ];
        }

        // Ordre stable (warehouse_id, product_id) pour éviter tout interblocage multi-lignes.
        uksort($normalized, static fn (string $a, string $b): int => strcmp($a, $b));
        $orderedPairs = array_values($normalized);
        $warehouseIds = array_values(array_unique(array_column($orderedPairs, 'warehouse_id')));
        sort($warehouseIds);

        $warehouses = DB::table('inventory_warehouses')
            ->where('organization_id', $organizationId)
            ->whereIn('id', $warehouseIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        foreach ($warehouseIds as $warehouseId) {
            $warehouse = $warehouses->get($warehouseId);
            if ($warehouse === null) {
                throw new InventoryDomainException('inventory.warehouse_not_found', 'Entrepôt introuvable pour l’entreprise active.');
            }
            if ($requireActiveWarehouse && $warehouse->status !== 'active') {
                throw new InventoryDomainException('inventory.warehouse_inactive', 'Cet entrepôt est inactif et ne peut pas recevoir de nouvelle opération.');
            }
        }

        $now = now();
        $rowsToInsert = array_map(static fn (array $pair): array => [
            'id' => (string) Str::uuid(),
            'organization_id' => $organizationId,
            'product_id' => $pair['product_id'],
            'warehouse_id' => $pair['warehouse_id'],
            'physical_qty' => '0.000',
            'reserved_qty' => '0.000',
            'alert_threshold' => null,
            'product_archived' => false,
            'created_at' => $now,
            'updated_at' => $now,
        ], $orderedPairs);

        DB::table('inventory_stock_levels')->insertOrIgnore($rowsToInsert);

        $locked = DB::table('inventory_stock_levels')
            ->where('organization_id', $organizationId)
            ->where(function ($query) use ($orderedPairs): void {
                foreach ($orderedPairs as $pair) {
                    $query->orWhere(function ($sub) use ($pair): void {
                        $sub->where('warehouse_id', $pair['warehouse_id'])
                            ->where('product_id', $pair['product_id']);
                    });
                }
            })
            ->orderBy('warehouse_id')
            ->orderBy('product_id')
            ->lockForUpdate()
            ->get();

        return $locked->keyBy(static fn (object $row): string => $row->warehouse_id.':'.$row->product_id);
    }

    public function markProductArchived(string $organizationId, string $productId): void
    {
        DB::table('inventory_stock_levels')
            ->where('organization_id', $organizationId)
            ->where('product_id', $productId)
            ->update([
                'product_archived' => true,
                'updated_at' => now(),
            ]);
    }
}
