<?php

declare(strict_types=1);

namespace Afree\Inventory\Contracts\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * Publié après validation de la transaction, lorsqu'une réception a été enregistrée.
 * Une réception augmente le physique et laisse un mouvement correspondant.
 */
final readonly class StockReceived implements ShouldDispatchAfterCommit
{
    public const NAME = 'inventory.stock.received';

    /**
     * @param string $quantity Chaîne décimale exacte (3 décimales), dans l'unité de Catalogue.
     * @param string $sourceReference Référence de source opaque fournie par l'appelant.
     */
    public function __construct(
        public string $organizationId,
        public string $movementId,
        public string $productId,
        public string $warehouseId,
        public string $quantity,
        public string $sourceReference,
    ) {}
}
