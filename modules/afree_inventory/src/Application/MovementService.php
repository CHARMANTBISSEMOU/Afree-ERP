<?php
declare(strict_types=1);

namespace Afree\Inventory\Application;

use Afree\Inventory\Contracts\Events\StockLevelLow;
use Afree\Inventory\Contracts\Events\StockMovementRecorded;
use Afree\Inventory\Domain\InventoryDomainException;
use Afree\Inventory\Domain\Quantity;
use Afree\Inventory\Domain\InventoryException;
use Afree\Inventory\Infrastructure\Models\StockMovement;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class MovementService
{
    public function __construct(private CatalogProductValidator $products) {}

    /** Entrée : ajoute $quantity au stock physique. */
    public function receive(string $org, string $productId, string $warehouseId, string $quantity, string $reason, ?string $sourceRef, string $key, ?int $userId): StockMovement
    {
        $payload = ['receipt', $productId, $warehouseId, $quantity, $reason, $sourceRef];

        return $this->idempotent($org, $key, $payload, function (string $hash) use ($org, $productId, $warehouseId, $quantity, $reason, $sourceRef, $key, $userId) {
            $this->checkQuantity($org, $productId, $quantity);
            $this->checkWarehouse($org, $warehouseId);

            $level = $this->lockLevel($org, $productId, $warehouseId);
            $this->changePhysical($level->id, $quantity);

            return $this->record($org, $productId, $warehouseId, 'receipt', $quantity, $reason, $sourceRef, $key, $hash, null, $userId);
        });
    }

    /** Sortie : retire $quantity, refusée si le disponible (physique - réservé) ne suffit pas. */
    public function issue(string $org, string $productId, string $warehouseId, string $quantity, string $reason, ?string $sourceRef, string $key, ?int $userId): StockMovement
    {
        $payload = ['issue', $productId, $warehouseId, $quantity, $reason, $sourceRef];

        return $this->idempotent($org, $key, $payload, function (string $hash) use ($org, $productId, $warehouseId, $quantity, $reason, $sourceRef, $key, $userId) {
            $this->checkQuantity($org, $productId, $quantity);
            $this->checkWarehouse($org, $warehouseId);

            $level = $this->lockLevel($org, $productId, $warehouseId);
            $this->checkAvailable($level->id, $quantity);
            $this->changePhysical($level->id, '-'.$quantity);
            $this->signalLowStockCrossing($level);

            return $this->record($org, $productId, $warehouseId, 'issue', $quantity, $reason, $sourceRef, $key, $hash, null, $userId);
        });
    }

    /** Transfert : sortie de A + entrée dans B, liées, dans la même transaction. */
    public function transfer(string $org, string $productId, string $fromId, string $toId, string $quantity, string $reason, ?string $sourceRef, string $key, ?int $userId): Collection
    {
        $payload = ['transfer', $productId, $fromId, $toId, $quantity, $reason, $sourceRef];

        $out = $this->idempotent($org, $key, $payload, function (string $hash) use ($org, $productId, $fromId, $toId, $quantity, $reason, $sourceRef, $key, $userId) {
            if ($fromId === $toId) {
                throw new InventoryException('inventory.same_warehouse', 'Le transfert demande deux entrepôts différents.');
            }
            $this->checkQuantity($org, $productId, $quantity);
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
            $this->signalLowStockCrossing($levels[$fromId]);

            $group = (string) Str::uuid();
            $out = $this->record($org, $productId, $fromId, 'transfer_out', $quantity, $reason, $sourceRef, $key, $hash, $group, $userId);
            $this->record($org, $productId, $toId, 'transfer_in', $quantity, $reason, $sourceRef, null, $hash, $group, $userId);

            return $out;
        });

        return StockMovement::query()
            ->where('organization_id', $org)
            ->where('transfer_group_id', $out->transfer_group_id)
            ->orderByDesc('type') // transfer_out puis transfer_in
            ->get();
    }

    /** Reconciles one already-counted item inside the locked inventory validation transaction. */
    public function reconcilePhysical(
        string $org, string $productId, string $warehouseId, Quantity $expected, Quantity $counted,
        ?string $reason, string $reference, ?int $userId,
    ): ?StockMovement {
        $level = $this->lockLevel($org, $productId, $warehouseId);
        $live = Quantity::fromDatabase($level->physical_qty);
        if ($live->milliUnits !== $expected->milliUnits) {
            throw new InventoryDomainException('inventory.count_stale', 'Le stock physique de cet article a changé depuis le comptage. Recomptez l’article avant de valider.');
        }
        if ($counted->isLessThan(Quantity::fromDatabase($level->reserved_qty))) {
            throw new InventoryDomainException('inventory.count_below_reserved', 'Le comptage est inférieur à la quantité déjà réservée. Traitez d’abord les réservations concernées.');
        }

        $delta = $counted->milliUnits - $live->milliUnits;
        if ($delta === 0) {
            return null;
        }
        if ($delta < 0 && $reason === null) {
            throw new InventoryDomainException('inventory.loss_reason_required', 'Précisez le motif du manque sur chaque ligne concernée (perte, casse, vol ou autre).');
        }

        $quantity = Quantity::fromMilliUnits(abs($delta))->toDatabase();
        $this->changePhysical($level->id, $delta < 0 ? '-'.$quantity : $quantity);
        if ($delta < 0) {
            $this->signalLowStockCrossing($level);
        }

        return $this->record(
            $org, $productId, $warehouseId, $delta < 0 ? 'adjustment_out' : 'adjustment_in',
            $quantity, $reason ?? 'Écart positif de comptage', $reference, null,
            hash('sha256', $reference.':'.$productId), null, $userId,
        );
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

    private function checkQuantity(string $org, string $productId, string $quantity): void
    {
        try {
            $product = $this->products->requireActiveStockable($org, $productId);
            if (preg_match('/^\d{1,11}(?:\.\d{1,3})?$/D', $quantity) !== 1) {
                throw new \InvalidArgumentException('La quantité doit avoir au plus 11 chiffres et 3 décimales.');
            }
            Quantity::parse($quantity, $product['allowedDecimals']);
        } catch (InventoryDomainException $e) {
            throw new InventoryException($e->errorCode, $e->getMessage());
        } catch (\InvalidArgumentException $e) {
            throw new InventoryException('inventory.invalid_quantity', $e->getMessage());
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
           ->whereRaw('ROUND(physical_qty - reserved_qty, 3) >= CAST(? AS numeric)', [$quantity])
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
           'INSERT INTO inventory_stock_levels (id, organization_id, product_id, warehouse_id, physical_qty, reserved_qty, created_at, updated_at)
             VALUES (?, ?, ?, ?, 0, 0, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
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
            'UPDATE inventory_stock_levels SET physical_qty = ROUND(physical_qty + CAST(? AS numeric), 3), updated_at = CURRENT_TIMESTAMP WHERE id = ?',
            [$delta, $levelId]
        );
    }

    private function signalLowStockCrossing(object $before): void
    {
        if ($before->alert_threshold === null) {
            return;
        }

        $threshold = Quantity::fromDatabase($before->alert_threshold);
        $reserved = Quantity::fromDatabase($before->reserved_qty);
        $previous = Quantity::fromDatabase($before->physical_qty)->availableAfterReserving($reserved);
        $physical = DB::table('inventory_stock_levels')->where('id', $before->id)->value('physical_qty');
        $available = Quantity::fromDatabase($physical)->availableAfterReserving($reserved);

        $reachesThreshold = !$previous->isLessThanOrEqual($threshold) && $available->isLessThanOrEqual($threshold);
        // Some consumers define low stock strictly below the threshold.
        $fallsBelowThreshold = !$previous->isLessThan($threshold) && $available->isLessThan($threshold);
        if ($reachesThreshold || $fallsBelowThreshold) {
            // The public StockLevelLow contract defers publication until the outer commit.
            event(new StockLevelLow(
                organizationId: $before->organization_id,
                productId: $before->product_id,
                warehouseId: $before->warehouse_id,
                availableQuantity: $available->toDatabase(),
                alertThreshold: $threshold->toDatabase(),
            ));
        }
    }

    private function record(string $org, string $productId, string $warehouseId, string $type, string $quantity, string $reason, ?string $sourceRef, ?string $key, string $hash, ?string $group, ?int $userId): StockMovement
    {
        $movement = StockMovement::create([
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

        // Only newly persisted movements publish, and the event waits for the outer commit.
        event(new StockMovementRecorded(
            organizationId: $org,
            movementId: $movement->id,
            productId: $productId,
            warehouseId: $warehouseId,
            type: $type,
            quantity: Quantity::fromDatabase($quantity)->toDatabase(),
            sourceReference: $sourceRef,
        ));

        return $movement;
    }
}