<?php

declare(strict_types=1);

namespace Afree\Inventory\Contracts\Dto;

/**
 * Mouvement de stock laissé par une variation du physique (réception, confirmation d'expédition).
 */
final readonly class StockMovementResult
{
    /**
     * @param string $type Type du mouvement : entrée, sortie, transfert ou ajustement.
     * @param string $quantity Chaîne décimale exacte (3 décimales), dans l'unité de Catalogue.
     * @param string $sourceReference Référence de source opaque fournie par l'appelant.
     */
    public function __construct(
        public string $organizationId,
        public string $movementId,
        public string $productId,
        public string $warehouseId,
        public string $type,
        public string $quantity,
        public string $sourceReference,
    ) {}
}
