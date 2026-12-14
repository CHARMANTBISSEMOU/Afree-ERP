<?php

declare(strict_types=1);

namespace Afree\Inventory\Contracts\Services;

use Afree\Inventory\Contracts\Dto\CommitReservationRequest;
use Afree\Inventory\Contracts\Dto\ReleaseReservationRequest;
use Afree\Inventory\Contracts\Dto\ReserveStockRequest;
use Afree\Inventory\Contracts\Dto\StockMovementResult;
use Afree\Inventory\Contracts\Dto\StockReservationResult;

/**
 * Réservation de stock pour les autres modules (Ventes, Achats).
 *
 * Les quantités sont des chaînes décimales exactes (3 décimales), dans l'unité de Catalogue.
 * Les références de source sont opaques. Chaque opération porte une clé d'idempotence :
 * un rejeu identique renvoie le résultat de l'appel initial sans nouvelle opération, et une clé
 * réutilisée avec des données différentes est refusée.
 * Une insuffisance de stock renvoie l'erreur inventory.insufficient_stock, sans modifier
 * ni les compteurs ni l'historique.
 */
interface StockReservationGateway
{
    /**
     * Réserve une quantité : le réservé augmente, le physique ne change pas.
     */
    public function reserve(ReserveStockRequest $request): StockReservationResult;

    /**
     * Libère une réservation : la quantité redevient disponible.
     */
    public function release(ReleaseReservationRequest $request): StockReservationResult;

    /**
     * Confirme une expédition : le physique diminue et le réservé est libéré dans la même transaction,
     * une seule fois. Le mouvement de sortie correspondant est retourné.
     */
    public function commit(CommitReservationRequest $request): StockMovementResult;
}
