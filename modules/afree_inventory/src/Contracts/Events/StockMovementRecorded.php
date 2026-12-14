<?php

declare(strict_types=1);

namespace Afree\Inventory\Contracts\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * Publié après validation de la transaction, lorsqu'un mouvement de stock a été enregistré.
 * Un mouvement validé n'est pas réécrit : une erreur se corrige par une opération corrective.
 */
final readonly class StockMovementRecorded implements ShouldDispatchAfterCommit
{
    public const NAME = 'inventory.stock.movement_recorded';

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
