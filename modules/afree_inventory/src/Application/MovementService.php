<?php
declare(strict_types=1);

namespace Afree\Inventory\Application;

use Afree\Catalog\Contracts\Services\ProductQuery;
use Afree\Inventory\Domain\InventoryException;
use Afree\Inventory\Infrastructure\Models\StockMovement;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class MovementService
{
    public function __construct(private ProductQuery $products) {}

    /** Entrée : ajoute $quantity au stock physique. */
    public function receive(string $org, string $productId, string $warehouseId, string $quantity, string $reason, ?string $sourceRef, string $key, ?int $userId): StockMovement
    {
        $payload = ['receipt', $productId, $warehouseId, $quantity, $sourceRef];

        return $this->idempotent($org, $key, $payload, function (string $hash) use ($org, $productId, $warehouseId, $quantity, $reason, $sourceRef, $key, $userId) {
            $this->checkQuantity($quantity);
            $this->checkProduct($org, $productId);
            $this->checkWarehouse($org, $warehouseId);

            $level = $this->lockLevel($org, $productId, $warehouseId);
            $this->changePhysical($level->id, $quantity);

            return $this->record($org, $productId, $warehouseId, 'receipt', $quantity, $reason, $sourceRef, $key, $hash, null, $userId);
        });
    }

    /** Sortie : retire $quantity, refusée si le disponible (physique - réservé) ne suffit pas. */
    public function issue(string $org, string $productId, string $warehouseId, string $quantity, string $reason, ?string $sourceRef, string $key, ?int $userId): StockMovement
    {
        $payload = ['issue', $productId, $warehouseId, $quantity, $sourceRef];

        return $this->idempotent($org, $key, $payload, function (string $hash) use ($org, $productId, $warehouseId, $quantity, $reason, $sourceRef, $key, $userId) {
            $this->checkQuantity($quantity);
            $this->checkProduct($org, $productId);
            $this->checkWarehouse($org, $warehouseId);

            $level = $this->lockLevel($org, $productId, $warehouseId);
            $this->checkAvailable($level->id, $quantity);
            $this->changePhysical($level->id, '-'.$quantity);

            return $this->record($org, $productId, $warehouseId, 'issue', $quantity, $reason, $sourceRef, $key, $hash, null, $userId);
        });
    }

    /** Transfert : sortie de A + entrée dans B, liées, dans la même transaction. */
    public function transfer(string $org, string $productId, string $fromId, string $toId, string $quantity, string $reason, ?string $sourceRef, string $key, ?int $userId): Collection
    {
        $payload = ['transfer', $productId, $fromId, $toId, $quantity, $sourceRef];

        $out = $this->idempotent($org, $key, $payload, function (string $hash) use ($org, $productId, $fromId, $toId, $quantity, $reason, $sourceRef, $key, $userId) {
            $this->checkQuantity($quantity);
            if ($fromId === $toId) {
                throw new InventoryException('inventory.same_warehouse', 'Le transfert demande deux entrepôts différents.');
            }
            $this->checkProduct($org, $productId);
            $this->checkWarehouse($org, $fromId);
            $this->checkWarehouse($org, $toId);

            // Verrouiller toujours dans le même ordre (tri des id) pour éviter les interblocages.
            $ids = [$fromId, $toId];
            sort($ids);
            $levels = [];
            foreach ($ids as $id) {
                $levels[$id] = $this->lockLevel($org, $productId, $id);
            }

            // Si la sortie échoue, l'exception annule toute la transaction : aucune entrée orpheline.
            $this->checkAvailable($levels[$fromId]->id, $quantity);
            $this->changePhysical($levels[$fromId]->id, '-'.$quantity);
            $this->changePhysical($levels[$toId]->id, $quantity);

            $group = (string) Str::uuid();
            $out = $this->record($org, $productId, $fromId, 'transfer_out', $quantity, $reason, $sourceRef, $key, $hash, $group, $userId);
            $this->record($org, $productId, $toId, 'transfer_in', $quantity, $reason, $sourceRef, $key.':in', $hash, $group, $userId);

            return $out;
        });

        return StockMovement::query()
            ->where('organization_id', $org)
            ->where('transfer_group_id', $out->transfer_group_id)
            ->orderByDesc('type') // transfer_out puis transfer_in
            ->get();
    }

    // ---------- Idempotence ----------

    private function idempotent(string $org, string $key, array $payload, Closure $work): StockMovement
    {
        $hash = hash('sha256', json_encode($payload));

        if ($existing = $this->findByKey($org, $key, $hash)) {
            return $existing; // appel rejoué : on renvoie le résultat déjà enregistré, sans rien recompter
        }

        try {
            return DB::transaction(fn () => $work($hash));
        } catch (UniqueConstraintViolationException $e) {
            // Deux appels identiques en même temps : l'autre a gagné, on renvoie son résultat.
            if ($existing = $this->findByKey($org, $key, $hash)) {
                return $existing;
            }
            throw $e;
        }
    }

    private function findByKey(string $org, string $key, string $hash): ?StockMovement
    {
        $movement = StockMovement::query()
            ->where('organization_id', $org)
            ->where('idempotency_key', $key)
            ->first();

        if ($movement !== null && $movement->request_hash !== $hash) {
            throw new InventoryException('inventory.idempotency_conflict', 'Cette clé a déjà servi pour une opération différente.', 409);
        }

        return $movement;
    }

    // ---------- Vérifications ----------

    private function checkQuantity(string $quantity): void
    {
        $valid = preg_match('/^\d{1,11}(\.\d{1,3})?$/', $quantity) === 1;
        if (!$valid || (float) $quantity <= 0) {
            throw new InventoryException('inventory.invalid_quantity', 'La quantité doit être positive (3 décimales au plus).');
        }
    }

    private function checkProduct(string $org, string $productId): void
    {
        $product = $this->products->findActive($org, $productId);
        if ($product === null || $product->archived || !$product->isStockable()) {
            throw new InventoryException('inventory.product_not_stockable', 'Article introuvable, archivé ou non stockable.');
        }
    }

    private function checkWarehouse(string $org, string $warehouseId): void
    {
        $ok = DB::table('inventory_warehouses')
            ->where('organization_id', $org)
            ->where('id', $warehouseId)
            ->where('status', 'active')
            ->exists();
        if (!$ok) {
            throw new InventoryException('inventory.warehouse_unavailable', 'Entrepôt introuvable ou inactif.');
        }
    }

    private function checkAvailable(string $levelId, string $quantity): void
    {
        $enough = DB::table('inventory_stock_levels')
            ->where('id', $levelId)
            ->whereRaw('quantity_on_hand - quantity_reserved >= CAST(? AS numeric)', [$quantity])
            ->exists();
        if (!$enough) {
            throw new InventoryException('inventory.insufficient_stock', 'Stock disponible insuffisant.', 409);
        }
    }

    // ---------- Écritures ----------

    /** Crée le niveau s'il n'existe pas (sans doublon grâce à la clé unique), puis le verrouille. */
    private function lockLevel(string $org, string $productId, string $warehouseId): object
    {
        DB::statement(
            'INSERT INTO inventory_stock_levels (id, organization_id, product_id, warehouse_id, quantity_on_hand, quantity_reserved, created_at, updated_at)
             VALUES (?, ?, ?, ?, 0, 0, now(), now())
             ON CONFLICT (organization_id, product_id, warehouse_id) DO NOTHING',
            [(string) Str::uuid(), $org, $productId, $warehouseId]
        );

        return DB::table('inventory_stock_levels')
            ->where('organization_id', $org)
            ->where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->lockForUpdate() // SELECT ... FOR UPDATE
            ->first();
    }

    /** Calcul fait par PostgreSQL en numeric : pas d'erreur d'arrondi PHP. */
    private function changePhysical(string $levelId, string $delta): void
    {
        DB::update(
            'UPDATE inventory_stock_levels SET quantity_on_hand = quantity_on_hand + CAST(? AS numeric), updated_at = now() WHERE id = ?',
            [$delta, $levelId]
        );
    }

    private function record(string $org, string $productId, string $warehouseId, string $type, string $quantity, string $reason, ?string $sourceRef, string $key, string $hash, ?string $group, ?int $userId): StockMovement
    {
        return StockMovement::create([
            'organization_id' => $org,
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'type' => $type,
            'quantity' => $quantity,
            'reason' => $reason,
            'source_reference' => $sourceRef,
            'idempotency_key' => $key,
            'request_hash' => $hash,
            'transfer_group_id' => $group,
            'status' => 'validated',
            'created_by' => $userId,
        ]);
    }
}