<?php

declare(strict_types=1);

namespace Afree\Inventory\Application;

use Afree\Inventory\Domain\InventoryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Notifications « stock sous le seuil » dans l'application. */
final class StockAlertService
{
    /**
     * Enregistre une alerte non vue. S'il y en a déjà une non vue pour le même article et
     * le même entrepôt, on la met à jour au lieu d'en créer une deuxième (pas de doublon).
     */
    public function raise(string $org, string $productId, string $warehouseId, string $available, string $threshold): void
    {
        DB::transaction(function () use ($org, $productId, $warehouseId, $available, $threshold): void {
            $open = DB::table('inventory_stock_alerts')
                ->where('organization_id', $org)
                ->where('product_id', $productId)
                ->where('warehouse_id', $warehouseId)
                ->where('status', 'open')
                ->lockForUpdate()
                ->first();

            if ($open !== null) {
                DB::table('inventory_stock_alerts')->where('id', $open->id)->update([
                    'available_qty' => $available,
                    'alert_threshold' => $threshold,
                    'updated_at' => now(),
                ]);

                return;
            }

            DB::table('inventory_stock_alerts')->insert([
                'id' => (string) Str::uuid(),
                'organization_id' => $org,
                'product_id' => $productId,
                'warehouse_id' => $warehouseId,
                'available_qty' => $available,
                'alert_threshold' => $threshold,
                'status' => 'open',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    }

    /** Nombre d'alertes non vues (pastille dans les onglets Stocks). */
    public function openCount(string $org): int
    {
        return DB::table('inventory_stock_alerts')
            ->where('organization_id', $org)
            ->where('status', 'open')
            ->count();
    }

    /** @return list<object> les dernières alertes (non vues d'abord) */
    public function recent(string $org, int $limit = 50): array
    {
        return DB::table('inventory_stock_alerts')
            ->where('organization_id', $org)
            ->orderByRaw("CASE WHEN status = 'open' THEN 0 ELSE 1 END")
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get()
            ->all();
    }

    /** Marque une alerte comme vue (seulement dans l'organisation active). */
    public function acknowledge(string $org, string $alertId, int $userId): void
    {
        $updated = DB::table('inventory_stock_alerts')
            ->where('organization_id', $org)
            ->where('id', $alertId)
            ->where('status', 'open')
            ->update([
                'status' => 'acknowledged',
                'acknowledged_by' => $userId,
                'acknowledged_at' => now(),
                'updated_at' => now(),
            ]);

        if ($updated === 0) {
            $exists = DB::table('inventory_stock_alerts')->where('organization_id', $org)->where('id', $alertId)->exists();
            if (!$exists) {
                throw new InventoryException('inventory.alert_not_found', 'Alerte introuvable.', 404);
            }
        }
    }

    /** Marque toutes les alertes non vues comme vues. */
    public function acknowledgeAll(string $org, int $userId): int
    {
        return DB::table('inventory_stock_alerts')
            ->where('organization_id', $org)
            ->where('status', 'open')
            ->update([
                'status' => 'acknowledged',
                'acknowledged_by' => $userId,
                'acknowledged_at' => now(),
                'updated_at' => now(),
            ]);
    }
}
