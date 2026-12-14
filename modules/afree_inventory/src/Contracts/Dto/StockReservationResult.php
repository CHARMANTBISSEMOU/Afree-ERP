<?php

declare(strict_types=1);

namespace Afree\Inventory\Contracts\Dto;

/**
 * État d'une réservation après une opération de réservation ou de libération.
 */
final readonly class StockReservationResult
{
    /**
     * @param string $quantity Chaîne décimale exacte (3 décimales), dans l'unité de Catalogue.
     * @param string $sourceReference Référence de source opaque fournie par l'appelant.
     * @param string $status Statut explicite de la réservation, défini par le domaine du module Stocks.
     */
    public function __construct(
        public string $organizationId,
        public string $reservationId,
        public string $productId,
        public string $warehouseId,
        public string $quantity,
        public string $sourceReference,
        public string $status,
    ) {}
}
