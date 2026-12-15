<?php

declare(strict_types=1);

namespace Afree\Inventory\Contracts\Services;

use Afree\Inventory\Contracts\Dto\ReceiveStockRequest;
use Afree\Inventory\Contracts\Dto\StockMovementResult;

/**
 * Réception de stock pour les autres modules (Achats).
 *
 * La quantité est une chaîne décimale exacte (3 décimales), dans l'unité de Catalogue,
 * strictement positive. La référence de source est opaque. Un rejeu avec la même clé d'idempotence
 * et les mêmes données ne crée pas une deuxième entrée ; une clé réutilisée avec des données
 * différentes est refusée.
 */
interface StockReceiver
{
    /**
     * Enregistre une entrée : le physique augmente et un mouvement correspondant est créé.
     */
    public function receive(ReceiveStockRequest $request): StockMovementResult;
}
