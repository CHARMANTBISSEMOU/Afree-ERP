<?php

declare(strict_types=1);

namespace Afree\Inventory\Contracts\Dto;

/**
 * Demande de réservation. Réserver ne sort pas physiquement le produit : seul le réservé augmente.
 */
final readonly class ReserveStockRequest
{
    /**
     * @param string $quantity Chaîne décimale exacte (3 décimales), dans l'unité de Catalogue. Strictement positive.
     * @param string $sourceReference Référence de source opaque fournie par l'appelant.
     * @param string $idempotencyKey Clé d'idempotence : un appel répété avec les mêmes données ne crée pas une deuxième réservation.
     */
    public function __construct(
        public string $organizationId,
        public string $productId,
        public string $warehouseId,
        public string $quantity,
        public string $sourceReference,
        public string $idempotencyKey,
    ) {}
}
