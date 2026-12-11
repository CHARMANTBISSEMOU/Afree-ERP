<?php

declare(strict_types=1);

namespace Afree\Sales\Stock;

use Afree\Sales\Stock\Contracts\StockBridge;
use Afree\Sales\Stock\Data\StockReservationRequest;
use Afree\Sales\Stock\Data\StockReservationResult;
use Throwable;

final class SalesStockCoordinator
{
    public function __construct(private StockBridge $stock)
    {
    }

    /**
     * Réserve toutes les lignes stockables d'une commande.
     * Si une ligne échoue, les réservations déjà créées dans le lot sont libérées.
     *
     * @param list<array{line_ref:string, product_ref:string, quantity:float|int}> $lines
     * @return array<string, StockReservationResult> Indexé par line_ref
     */
    public function reserveOrderLines(string $organizationId, string $orderRef, array $lines): array
    {
        $created = [];

        try {
            foreach ($lines as $line) {
                $availability = $this->stock->availability($organizationId, $line['product_ref']);
                if (!$availability->stockable) {
                    continue;
                }

                $request = new StockReservationRequest(
                    organizationId: $organizationId,
                    orderRef: $orderRef,
                    lineRef: $line['line_ref'],
                    productRef: $line['product_ref'],
                    quantity: (float) $line['quantity'],
                );

                $created[$line['line_ref']] = $this->stock->reserve($request);
            }
        } catch (Throwable $e) {
            foreach ($created as $reservation) {
                try {
                    $this->stock->release($organizationId, $reservation->reservationRef, 'compensation_commande');
                } catch (Throwable) {
                    // Conserve l'exception métier initiale (ex. InsufficientStockException).
                }
            }

            throw $e;
        }

        return $created;
    }

    /** @param list<string> $reservationRefs */
    public function cancelReservations(string $organizationId, array $reservationRefs, string $reason = 'annulation_vente'): void
    {
        foreach ($reservationRefs as $ref) {
            $this->stock->release($organizationId, $ref, $reason);
        }
    }

    /** @param list<array{reservation_ref:string, quantity?:float|int|null}> $deliveries */
    public function deliverReservations(string $organizationId, array $deliveries): void
    {
        foreach ($deliveries as $item) {
            $qty = isset($item['quantity']) ? (float) $item['quantity'] : null;
            $this->stock->commitDelivery($organizationId, $item['reservation_ref'], $qty);
        }
    }
}
