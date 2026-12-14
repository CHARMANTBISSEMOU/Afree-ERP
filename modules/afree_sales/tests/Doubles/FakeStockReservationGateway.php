<?php

declare(strict_types=1);

namespace Afree\Sales\Tests\Doubles;

use Afree\Sales\Application\Ports\DependencyError;
use Afree\Sales\Application\Ports\ReservationRequest;
use Afree\Sales\Application\Ports\StockReservationGateway;

/** Stock en mémoire. Quantités comptées en dix-millièmes entiers. */
final class FakeStockReservationGateway implements StockReservationGateway
{
    public bool $available = true;

    private array $stock = [];

    private array $reservations = [];

    private array $done = [];

    public function setStock(string $organizationId, string $productId, string $quantity): void
    {
        $this->stock[$organizationId][$productId] = self::units($quantity);
    }

    /** Quantité encore réservable. */
    public function availableUnits(string $organizationId, string $productId): int
    {
        return $this->stock[$organizationId][$productId] ?? 0;
    }

    public function reserve(string $organizationId, ReservationRequest $request): string
    {
        $this->guard();
        $key = $organizationId.'|reserve|'.$request->idempotencyKey;
        if (isset($this->done[$key])) {
            return $this->done[$key];
        }
        $units = self::units($request->quantity);
        if ($units > $this->availableUnits($organizationId, $request->productId)) {
            throw new DependencyError('inventory.insufficient_stock');
        }
        $this->stock[$organizationId][$request->productId] -= $units;
        $reference = 'RES-'.(count($this->reservations) + 1);
        $this->reservations[$reference] = [$organizationId, $request->productId, $units];

        return $this->done[$key] = $reference;
    }

    public function release(string $organizationId, string $reservationReference, string $idempotencyKey): void
    {
        $this->guard();
        [, $productId, $remaining] = $this->reservation($organizationId, $reservationReference);
        $this->stock[$organizationId][$productId] += $remaining;
        $this->reservations[$reservationReference][2] = 0;
    }

    public function commit(string $organizationId, string $reservationReference, string $quantity, string $idempotencyKey): string
    {
        $this->guard();
        $key = $organizationId.'|commit|'.$idempotencyKey;
        if (isset($this->done[$key])) {
            return $this->done[$key];
        }
        $units = self::units($quantity);
        if ($units > $this->reservation($organizationId, $reservationReference)[2]) {
            throw new DependencyError('inventory.insufficient_reservation');
        }
        $this->reservations[$reservationReference][2] -= $units;

        return $this->done[$key] = 'MVT-'.(count($this->done) + 1);
    }

    private function reservation(string $organizationId, string $reference): array
    {
        $found = $this->reservations[$reference] ?? null;
        if ($found === null || $found[0] !== $organizationId) {
            throw new DependencyError('inventory.reservation_not_found');
        }

        return $found;
    }

    private function guard(): void
    {
        if (! $this->available) {
            throw new DependencyError('inventory.unavailable');
        }
    }

    private static function units(string $quantity): int
    {
        [$whole, $fraction] = array_pad(explode('.', $quantity), 2, '');

        return (int) $whole * 10000 + (int) str_pad($fraction, 4, '0');
    }
}
