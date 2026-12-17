<?php

declare(strict_types=1);

namespace Afree\Inventory\Application;

use Afree\Inventory\Domain\AdjustmentStatus;
use Afree\Inventory\Domain\InventoryDomainException;
use Afree\Inventory\Domain\Quantity;
use Afree\Inventory\Infrastructure\Models\StockAdjustment;
use Afree\Inventory\Infrastructure\Models\StockAdjustmentLine;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class AdjustmentService
{
    public function __construct(
        private readonly CatalogProductValidator $catalog,
        private readonly MovementService $movements,
    ) {}

    /** Ouvre un inventaire en brouillon pour un entrepôt actif. */
    public function createDraft(string $organizationId, string $warehouseId, string $reason, ?string $notes, ?int $userId): StockAdjustment
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new InventoryDomainException('inventory.reason_required', 'Le motif de l’inventaire est obligatoire.');
        }

        return DB::transaction(function () use ($organizationId, $warehouseId, $reason, $notes, $userId): StockAdjustment {
            $this->requireActiveWarehouse($organizationId, $warehouseId);

            return StockAdjustment::create([
                'organization_id' => $organizationId,
                'reference' => $this->nextReference($organizationId),
                'warehouse_id' => $warehouseId,
                'status' => AdjustmentStatus::Draft,
                'reason' => $reason,
                'notes' => $notes,
                'created_by' => $userId,
                'updated_by' => $userId,
            ]);
        });
    }

    /** Enregistre (ou corrige) la quantité comptée d'un article dans un brouillon. */
    public function recordCount(string $organizationId, string $adjustmentId, string $productId, string $countedQty, ?string $reason, ?int $userId): StockAdjustmentLine
    {
        return DB::transaction(function () use ($organizationId, $adjustmentId, $productId, $countedQty, $reason, $userId): StockAdjustmentLine {
            $adjustment = $this->lockDraft($organizationId, $adjustmentId);

            // L'article doit exister, être actif et stockable (contrat Catalogue).
            $checked = $this->catalog->requireActiveStockable($organizationId, $productId);

            try {
                if (preg_match('/^\d{1,11}(?:\.\d{1,3})?$/D', $countedQty) !== 1) {
                    throw new InvalidArgumentException('La quantité doit avoir au plus 11 chiffres et 3 décimales.');
                }
                $counted = Quantity::parse($countedQty, $checked['allowedDecimals'], allowZero: true);
            } catch (InvalidArgumentException $e) {
                throw new InventoryDomainException('inventory.invalid_quantity', $e->getMessage());
            }

            $expected = $this->currentPhysical($organizationId, $adjustment->warehouse_id, $productId);
            $reason = $reason !== null && trim($reason) !== '' ? trim($reason) : null;

            $line = StockAdjustmentLine::firstOrNew([
                'organization_id' => $organizationId,
                'adjustment_id' => $adjustment->id,
                'product_id' => $productId,
            ]);
            if (!$line->exists) {
                $line->created_by = $userId;
            }
            $line->fill([
                'expected_qty' => $expected->toDatabase(),
                'counted_qty' => $counted->toDatabase(),
                'difference_qty' => self::signedDifference($counted, $expected),
                'reason' => $reason,
                'updated_by' => $userId,
            ])->save();

            return $line;
        });
    }

    /** Validates a physical count, keeping the original reference on every movement. */
    public function validate(string $organizationId, string $adjustmentId, ?int $userId): StockAdjustment
    {
        return DB::transaction(function () use ($organizationId, $adjustmentId, $userId): StockAdjustment {
            $adjustment = $this->lockAdjustment($organizationId, $adjustmentId);
            if ($adjustment->status === AdjustmentStatus::Validated) {
                return $adjustment;
            }
            $this->requireDraft($adjustment);
            $this->requireActiveWarehouse($organizationId, $adjustment->warehouse_id);

            // Consistent lock order across two counts in the same warehouse.
            $lines = $adjustment->lines()->orderBy('product_id')->get();
            if ($lines->isEmpty() || $lines->contains(fn (StockAdjustmentLine $line): bool => $line->counted_qty === null)) {
                throw new InventoryDomainException('inventory.count_required', 'Enregistrez le comptage des articles avant de valider.');
            }

            foreach ($lines as $line) {
                $this->catalog->requireActiveStockable($organizationId, $line->product_id);
                $movement = $this->movements->reconcilePhysical(
                    $organizationId, $line->product_id, $adjustment->warehouse_id,
                    Quantity::fromDatabase($line->expected_qty), Quantity::fromDatabase($line->counted_qty),
                    $line->reason, $adjustment->reference, $userId,
                );
                if ($movement !== null) {
                    $line->update(['movement_id' => $movement->id]);
                }
            }

            $adjustment->update([
                'status' => AdjustmentStatus::Validated,
                'validated_by' => $userId,
                'validated_at' => now(),
                'updated_by' => $userId,
            ]);

            return $adjustment;
        }, attempts: 3);
    }

    /** Annule un brouillon. Rien n'est supprimé, l'historique reste visible. */
    public function cancel(string $organizationId, string $adjustmentId, ?int $userId): StockAdjustment
    {
        return DB::transaction(function () use ($organizationId, $adjustmentId, $userId): StockAdjustment {
            $adjustment = $this->lockDraft($organizationId, $adjustmentId);
            $adjustment->update([
                'status' => AdjustmentStatus::Cancelled,
                'updated_by' => $userId,
            ]);

            return $adjustment;
        });
    }

    // ---------- Outils internes ----------

    private function lockDraft(string $organizationId, string $adjustmentId): StockAdjustment
    {
        $adjustment = $this->lockAdjustment($organizationId, $adjustmentId);
        $this->requireDraft($adjustment);

        return $adjustment;
    }

    private function lockAdjustment(string $organizationId, string $adjustmentId): StockAdjustment
    {
        $adjustment = StockAdjustment::query()
            ->where('organization_id', $organizationId)
            ->where('id', $adjustmentId)
            ->lockForUpdate()
            ->first();

        if ($adjustment === null) {
            throw new InventoryDomainException('inventory.adjustment_not_found', 'Inventaire introuvable pour l’entreprise active.');
        }
        return $adjustment;
    }

    private function requireDraft(StockAdjustment $adjustment): void
    {
        if ($adjustment->status !== AdjustmentStatus::Draft) {
            throw new InventoryDomainException('inventory.adjustment_not_editable', 'Cet inventaire est déjà validé ou annulé.');
        }
    }

    private function requireActiveWarehouse(string $organizationId, string $warehouseId): void
    {
        $warehouse = DB::table('inventory_warehouses')
            ->where('organization_id', $organizationId)
            ->where('id', $warehouseId)
            ->first();

        if ($warehouse === null) {
            throw new InventoryDomainException('inventory.warehouse_not_found', 'Entrepôt introuvable pour l’entreprise active.');
        }
        if ($warehouse->status !== 'active') {
            throw new InventoryDomainException('inventory.warehouse_inactive', 'Cet entrepôt est inactif.');
        }
    }

    private function currentPhysical(string $organizationId, string $warehouseId, string $productId): Quantity
    {
        $raw = DB::table('inventory_stock_levels')
            ->where('organization_id', $organizationId)
            ->where('warehouse_id', $warehouseId)
            ->where('product_id', $productId)
            ->value('physical_qty');

        return Quantity::fromDatabase($raw);
    }

    /** Numéro lisible INV-2026-0001, unique par entreprise (verrou pour éviter deux numéros identiques). */
    private function nextReference(string $organizationId): string
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['inventory_adjustments:'.$organizationId]);
        }

        $prefix = 'INV-'.now()->format('Y').'-';
        $last = StockAdjustment::query()
            ->where('organization_id', $organizationId)
            ->where('reference', 'like', $prefix.'%')
            ->max('reference');

        $next = $last === null ? 1 : ((int) substr((string) $last, strlen($prefix))) + 1;

        return $prefix.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }

    /** Écart signé : compté - théorique (négatif s'il manque des articles). */
    public static function signedDifference(Quantity $counted, Quantity $expected): string
    {
        $delta = $counted->milliUnits - $expected->milliUnits;
        $absolute = Quantity::fromMilliUnits(abs($delta))->toDatabase();

        return $delta < 0 ? '-'.$absolute : $absolute;
    }
}
