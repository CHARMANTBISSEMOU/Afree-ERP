<?php

declare(strict_types=1);

namespace Afree\Inventory\Contracts\Services;

use Afree\Inventory\Contracts\Dto\StockAvailability;
use Afree\Inventory\Contracts\Dto\WarehouseStockLevel;
use Afree\Inventory\Contracts\Dto\WarehouseSummary;

/**
 * Contrat public de consultation des disponibilités et entrepôts.
 *
 * Toutes les méthodes exigent l'identifiant d'organisation de confiance côté appelant,
 * retournent des DTO immuables (jamais de modèles Eloquent) et expriment les quantités
 * dans l'unité de Catalogue sous forme de chaînes décimales exactes (3 décimales).
 * Les appels répétés sont sans effet de bord (lecture seule).
 */
interface StockQuery
{
    public function getAvailability(string $organizationId, string $productId, ?string $warehouseId = null): ?StockAvailability;

    public function getWarehouseLevel(string $organizationId, string $productId, string $warehouseId): ?WarehouseStockLevel;

    public function isAvailable(string $organizationId, string $productId, string $quantity, ?string $warehouseId = null): bool;

    /** @return list<WarehouseSummary> */
    public function listWarehouses(string $organizationId, bool $activeOnly = true): array;

    public function resolveDefaultWarehouse(string $organizationId): ?WarehouseSummary;
}
