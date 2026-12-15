<?php

declare(strict_types=1);

namespace Afree\Inventory\Application;

use Afree\Inventory\Contracts\Dto\StockReservation;
use Afree\Inventory\Contracts\Events\StockLevelLow;
use Afree\Inventory\Contracts\Events\StockMovementRecorded;
use Afree\Inventory\Contracts\Events\StockReservationReleased;
use Afree\Inventory\Contracts\Events\StockReserved;
use Afree\Inventory\Contracts\Services\PartialStockReservationGateway;
use Afree\Inventory\Contracts\Services\StockReservationGateway;
use Afree\Inventory\Domain\InventoryDomainException;
use Afree\Inventory\Domain\InventoryException;
use Afree\Inventory\Domain\Quantity;
use Afree\Inventory\Infrastructure\Models\StockMovement;
use Afree\Inventory\Infrastructure\Repositories\StockLevelStore;
use Closure;
use DateTimeImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class InventoryReservationService implements StockReservationGateway, PartialStockReservationGateway
{
    public function __construct(
        private readonly CatalogProductValidator $products,
        private readonly StockLevelStore $levels,
    ) {}

    public function reserve(
        string $organizationId,
        string $productId,
        string $warehouseId,
        string $quantity,
        string $sourceReference,
        string $idempotencyKey,
        ?int $userId = null,
    ): StockReservation {
        $this->requireUuid($organizationId, 'inventory.organization_invalid');
        $this->requireUuid($productId, 'inventory.product_not_found');
        $this->requireUuid($warehouseId, 'inventory.warehouse_not_found');
        $this->requireSourceReference($sourceReference);
        $idempotencyKey = $this->normalizeIdempotencyKey($idempotencyKey);
        $quantity = trim($quantity);
        $payload = ['reserve', $productId, $warehouseId, $quantity, $sourceReference];

        return $this->executeIdempotently(
            $organizationId,
            $idempotencyKey,
            $payload,
            function (string $requestHash) use ($organizationId, $productId, $warehouseId, $quantity, $sourceReference, $userId): array {
                ['allowedDecimals' => $allowedDecimals] = $this->products->requireActiveStockable($organizationId, $productId);
                $normalizedQuantity = $this->parseQuantity($quantity, $allowedDecimals)->toDatabase();
                $lockedLevels = $this->levels->lockOrCreate($organizationId, [[
                    'product_id' => $productId,
                    'warehouse_id' => $warehouseId,
                ]]);
                $level = $lockedLevels->get($warehouseId.':'.$productId);
                if ($level === null) {
                    throw new InventoryDomainException('inventory.stock_level_unavailable', 'Le niveau de stock ne peut pas être créé.');
                }

                $requested = Quantity::fromDatabase($normalizedQuantity);
                $physical = Quantity::fromDatabase((string) $level->physical_qty);
                $reserved = Quantity::fromDatabase((string) $level->reserved_qty);
                if ($physical->milliUnits - $reserved->milliUnits < $requested->milliUnits) {
                    throw new InventoryException('inventory.insufficient_stock', 'Stock disponible insuffisant.', 409);
                }

                $newReserved = Quantity::fromMilliUnits($reserved->milliUnits + $requested->milliUnits);
                DB::table('inventory_stock_levels')
                    ->where('organization_id', $organizationId)
                    ->where('id', $level->id)
                    ->update(['reserved_qty' => $newReserved->toDatabase(), 'updated_at' => now()]);

                $reservationId = (string) Str::uuid();
                $now = now();
                DB::table('inventory_reservations')->insert([
                    'id' => $reservationId,
                    'organization_id' => $organizationId,
                    'product_id' => $productId,
                    'warehouse_id' => $warehouseId,
                    'source_reference' => $sourceReference,
                    'quantity' => $normalizedQuantity,
                    'status' => 'reserved',
                    'created_by' => $userId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                $reservation = $this->reservation($organizationId, $reservationId);

                return [$reservation, new StockReserved(
                    $organizationId,
                    $reservationId,
                    $productId,
                    $warehouseId,
                    $normalizedQuantity,
                    $sourceReference,
                )];
            },
        );
    }

    public function release(string $organizationId, string $reservationId, string $idempotencyKey): StockReservation
    {
        $this->requireUuid($organizationId, 'inventory.organization_invalid');
        $this->requireUuid($reservationId, 'inventory.reservation_not_found');
        $idempotencyKey = $this->normalizeIdempotencyKey($idempotencyKey);

        return $this->executeIdempotently(
            $organizationId,
            $idempotencyKey,
            ['release', $reservationId],
            function () use ($organizationId, $reservationId): array {
                $reservation = $this->lockReservation($organizationId, $reservationId);
                if ($reservation->status === 'released') {
                    return [$this->toDto($reservation), null];
                }
                if ($reservation->status !== 'reserved') {
                    throw new InventoryException('inventory.reservation_not_releasable', 'Cette réservation a déjà été expédiée.', 409);
                }

                $level = $this->lockReservationLevel($organizationId, $reservation);
                $quantity = $this->remainingQuantity($reservation);
                $reserved = Quantity::fromDatabase((string) $level->reserved_qty);
                if ($reserved->milliUnits < $quantity->milliUnits) {
                    throw new InventoryException('inventory.reservation_balance_inconsistent', 'Le compteur réservé ne correspond pas à la réservation.', 409);
                }

                $remaining = Quantity::fromMilliUnits($reserved->milliUnits - $quantity->milliUnits);
                $now = now();
                DB::table('inventory_stock_levels')
                    ->where('organization_id', $organizationId)
                    ->where('id', $level->id)
                    ->update(['reserved_qty' => $remaining->toDatabase(), 'updated_at' => $now]);
                DB::table('inventory_reservations')
                    ->where('organization_id', $organizationId)
                    ->where('id', $reservationId)
                    ->update(['status' => 'released', 'updated_at' => $now]);

                $updated = $this->reservation($organizationId, $reservationId);

                return [$updated, new StockReservationReleased(
                    $organizationId,
                    $reservationId,
                    $reservation->product_id,
                    $reservation->warehouse_id,
                    $quantity->toDatabase(),
                    $reservation->source_reference,
                )];
            },
        );
    }

    public function commit(
        string $organizationId,
        string $reservationId,
        string $idempotencyKey,
        ?int $userId = null,
    ): StockReservation {
        $this->requireUuid($organizationId, 'inventory.organization_invalid');
        $this->requireUuid($reservationId, 'inventory.reservation_not_found');
        $idempotencyKey = $this->normalizeIdempotencyKey($idempotencyKey);

        return $this->executeIdempotently(
            $organizationId,
            $idempotencyKey,
            ['commit', $reservationId],
            function (string $requestHash) use ($organizationId, $reservationId, $userId): array {
                $reservation = $this->lockReservation($organizationId, $reservationId);
                if ($reservation->status === 'committed') {
                    return [$this->toDto($reservation), null];
                }
                if ($reservation->status !== 'reserved') {
                    throw new InventoryException('inventory.reservation_not_committable', 'Cette réservation a été libérée et ne peut pas être expédiée.', 409);
                }

                return $this->recordShipment(
                    $organizationId, $reservation, $this->remainingQuantity($reservation),
                    'reservation-commit:'.$reservationId, $requestHash, $userId,
                );
            },
        );
    }

    public function commitPartial(
        string $organizationId,
        string $reservationId,
        string $quantity,
        string $idempotencyKey,
        ?int $userId = null,
    ): string {
        $this->requireUuid($organizationId, 'inventory.organization_invalid');
        $this->requireUuid($reservationId, 'inventory.reservation_not_found');
        $key = $this->normalizeIdempotencyKey($idempotencyKey);
        $normalized = $this->parseQuantity($quantity, Quantity::SCALE)->toDatabase();
        $movementKey = 'reservation-partial:'.hash('sha256', $key);

        $this->executeIdempotently(
            $organizationId,
            $key,
            ['commit', $reservationId, 'partial', $normalized],
            function (string $requestHash) use ($organizationId, $reservationId, $normalized, $movementKey, $userId): array {
                $reservation = $this->lockReservation($organizationId, $reservationId);
                if ($reservation->status !== 'reserved') {
                    throw new InventoryException('inventory.reservation_not_committable', 'Cette réservation ne peut plus être expédiée.', 409);
                }
                ['allowedDecimals' => $allowedDecimals] = $this->products->requireActiveStockable($organizationId, $reservation->product_id);
                $quantity = $this->parseQuantity($normalized, $allowedDecimals);

                return $this->recordShipment($organizationId, $reservation, $quantity, $movementKey, $requestHash, $userId);
            },
        );

        $movementId = DB::table('inventory_movements')
            ->where('organization_id', $organizationId)
            ->where('idempotency_key', $movementKey)
            ->value('id');

        if (!is_string($movementId)) {
            throw new InventoryDomainException('inventory.shipment_movement_missing', 'Le mouvement de sortie associé est introuvable.');
        }

        return $movementId;
    }

    private function remainingQuantity(object $reservation): Quantity
    {
        return Quantity::fromDatabase((string) $reservation->quantity)
            ->subtract(Quantity::fromDatabase((string) $reservation->fulfilled_quantity));
    }

    /** @return array{StockReservation, StockMovementRecorded} */
    private function recordShipment(
        string $organizationId,
        object $reservation,
        Quantity $quantity,
        string $movementKey,
        string $requestHash,
        ?int $userId,
    ): array {
        $remaining = $this->remainingQuantity($reservation);
        if (!$quantity->isPositive() || $remaining->isLessThan($quantity)) {
            throw new InventoryException('inventory.quantity_exceeds_reservation', 'La quantité à expédier dépasse le reliquat réservé.', 409);
        }

        $level = $this->lockReservationLevel($organizationId, $reservation);
        $physical = Quantity::fromDatabase((string) $level->physical_qty);
        $reserved = Quantity::fromDatabase((string) $level->reserved_qty);
        if ($reserved->isLessThan($remaining) || $physical->isLessThan($remaining)) {
            throw new InventoryException('inventory.reservation_balance_inconsistent', 'Le stock physique ou réservé ne couvre pas cette réservation.', 409);
        }

        $now = now();
        DB::table('inventory_stock_levels')
            ->where('organization_id', $organizationId)
            ->where('id', $level->id)
            ->update([
                'physical_qty' => $physical->subtract($quantity)->toDatabase(),
                'reserved_qty' => $reserved->subtract($quantity)->toDatabase(),
                'updated_at' => $now,
            ]);
        DB::table('inventory_reservations')
            ->where('organization_id', $organizationId)
            ->where('id', $reservation->id)
            ->update([
                'fulfilled_quantity' => Quantity::fromDatabase((string) $reservation->fulfilled_quantity)->add($quantity)->toDatabase(),
                'status' => $remaining->milliUnits === $quantity->milliUnits ? 'committed' : 'reserved',
                'updated_at' => $now,
            ]);

        $movement = StockMovement::create([
            'organization_id' => $organizationId,
            'product_id' => $reservation->product_id,
            'warehouse_id' => $reservation->warehouse_id,
            'type' => 'issue',
            'quantity' => $quantity->toDatabase(),
            'reason' => 'Expédition confirmée depuis la réservation '.$reservation->id,
            'source_reference' => $reservation->source_reference,
            'idempotency_key' => $movementKey,
            'request_hash' => $requestHash,
            'transfer_group_id' => null,
            'status' => 'validated',
            'created_by' => $userId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // A shipment consumes physical and reserved units together; publish the
        // resulting available level only for a newly recorded (non-replayed) movement.
        $threshold = $level->alert_threshold;
        if ($threshold !== null) {
            $limit = Quantity::fromDatabase((string) $threshold);
            $available = $physical->subtract($quantity)->availableAfterReserving($reserved->subtract($quantity));
            if ($available->isLessThanOrEqual($limit)) {
                // StockLevelLow is delivered after the outer Sales transaction commits.
                event(new StockLevelLow(
                    organizationId: $organizationId,
                    productId: $reservation->product_id,
                    warehouseId: $reservation->warehouse_id,
                    availableQuantity: $available->toDatabase(),
                    alertThreshold: $limit->toDatabase(),
                ));
            }
        }

        return [$this->reservation($organizationId, $reservation->id), new StockMovementRecorded(
            $organizationId,
            $movement->id,
            $reservation->product_id,
            $reservation->warehouse_id,
            'issue',
            $quantity->toDatabase(),
            $reservation->source_reference,
        )];
    }


    /**
     * @param list<string> $payload
     * @param Closure(string): array{0: StockReservation, 1: object|null} $work
     */
    private function executeIdempotently(string $organizationId, string $key, array $payload, Closure $work): StockReservation
    {
        $hash = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
        if ($operation = $this->findOperation($organizationId, $key)) {
            return $this->resultForOperation($operation, $hash);
        }

        try {
            [$reservation, $event] = DB::transaction(function () use ($organizationId, $key, $hash, $payload, $work): array {
                if ($operation = DB::table('inventory_reservation_operations')
                    ->where('organization_id', $organizationId)
                    ->where('idempotency_key', $key)
                    ->lockForUpdate()
                    ->first()) {
                    return [$this->resultForOperation($operation, $hash), null];
                }

                DB::table('inventory_reservation_operations')->insert([
                    'id' => (string) Str::uuid(),
                    'organization_id' => $organizationId,
                    'reservation_id' => null,
                    'operation' => $payload[0],
                    'idempotency_key' => $key,
                    'request_hash' => $hash,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                [$reservation, $event] = $work($hash);
                DB::table('inventory_reservation_operations')
                    ->where('organization_id', $organizationId)
                    ->where('idempotency_key', $key)
                    ->update(['reservation_id' => $reservation->id, 'updated_at' => now()]);

                return [$reservation, $event];
            }, 3);
        } catch (UniqueConstraintViolationException $exception) {
            $operation = $this->findOperation($organizationId, $key);
            if ($operation === null) {
                throw $exception;
            }

            return $this->resultForOperation($operation, $hash);
        }

        if ($event !== null) {
            if ($payload[0] === 'commit' && ($payload[2] ?? null) === 'partial' && DB::transactionLevel() > 0) {
                DB::afterCommit(static fn () => event($event));
            } else {
                event($event);
            }
        }

        return $reservation;
    }

    private function findOperation(string $organizationId, string $key): ?object
    {
        return DB::table('inventory_reservation_operations')
            ->where('organization_id', $organizationId)
            ->where('idempotency_key', $key)
            ->first();
    }

    private function resultForOperation(object $operation, string $hash): StockReservation
    {
        if (!hash_equals((string) $operation->request_hash, $hash)) {
            throw new InventoryException('inventory.idempotency_conflict', 'Cette clé a déjà servi pour une autre demande.', 409);
        }
        if (!is_string($operation->reservation_id) || $operation->reservation_id === '') {
            throw new InventoryException('inventory.idempotency_incomplete', 'La demande idempotente est incomplète.', 409);
        }

        return $this->reservation((string) $operation->organization_id, $operation->reservation_id);
    }

    private function lockReservation(string $organizationId, string $reservationId): object
    {
        $reservation = DB::table('inventory_reservations')
            ->where('organization_id', $organizationId)
            ->where('id', $reservationId)
            ->lockForUpdate()
            ->first();

        if ($reservation === null) {
            throw new InventoryException('inventory.reservation_not_found', 'Réservation introuvable.', 404);
        }

        return $reservation;
    }

    private function lockReservationLevel(string $organizationId, object $reservation): object
    {
        $levels = $this->levels->lockOrCreate($organizationId, [[
            'product_id' => $reservation->product_id,
            'warehouse_id' => $reservation->warehouse_id,
        ]], requireActiveWarehouse: false);
        $level = $levels->get($reservation->warehouse_id.':'.$reservation->product_id);

        if ($level === null) {
            throw new InventoryDomainException('inventory.stock_level_unavailable', 'Le niveau de stock de la réservation est introuvable.');
        }

        return $level;
    }

    private function reservation(string $organizationId, string $reservationId): StockReservation
    {
        $row = DB::table('inventory_reservations')
            ->where('organization_id', $organizationId)
            ->where('id', $reservationId)
            ->first();

        if ($row === null) {
            throw new InventoryException('inventory.reservation_not_found', 'Réservation introuvable.', 404);
        }

        return $this->toDto($row);
    }

    private function toDto(object $row): StockReservation
    {
        return new StockReservation(
            (string) $row->id,
            (string) $row->product_id,
            (string) $row->warehouse_id,
            (string) $row->quantity,
            (string) $row->source_reference,
            (string) $row->status,
            new DateTimeImmutable((string) $row->created_at),
            new DateTimeImmutable((string) $row->updated_at),
        );
    }

    private function parseQuantity(string $quantity, int $allowedDecimals): Quantity
    {
        try {
            return Quantity::parse($quantity, $allowedDecimals);
        } catch (InvalidArgumentException $exception) {
            throw new InventoryException('inventory.invalid_quantity', $exception->getMessage());
        }
    }

    private function normalizeIdempotencyKey(string $key): string
    {
        $key = trim($key);
        if ($key === '' || strlen($key) > 120 || preg_match('/[\x00-\x1F\x7F]/', $key) === 1) {
            throw new InventoryException('inventory.idempotency_key_required', 'Une clé d’idempotence valide est obligatoire.');
        }

        return $key;
    }

    private function requireSourceReference(string $reference): void
    {
        if (trim($reference) === '' || strlen($reference) > 120) {
            throw new InventoryException('inventory.source_reference_required', 'Une référence source opaque de 1 à 120 caractères est obligatoire.');
        }
    }

    private function requireUuid(string $value, string $errorCode): void
    {
        if (!Str::isUuid($value)) {
            throw new InventoryException($errorCode, 'Identifiant invalide.');
        }
    }
}
