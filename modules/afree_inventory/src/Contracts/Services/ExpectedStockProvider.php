<?php

declare(strict_types=1);

namespace Afree\Inventory\Contracts\Services;

/**
 * Contrat facultatif alimenté par les modules amont (ex. Achats) pour fournir
 * la quantité attendue sans jamais l'assimiler au stock physiquement disponible.
 */
interface ExpectedStockProvider
{
    /**
     * @param list<string> $productIds
     * @return array<string, string> Map productId => decimal string (scale 3)
     */
    public function expectedQuantitiesByProduct(string $organizationId, array $productIds, ?string $warehouseId = null): array;
}
