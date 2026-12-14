<?php

declare(strict_types=1);

namespace Afree\Inventory\Application;

use Afree\Catalog\Contracts\Dto\ProductSummary;
use Afree\Catalog\Contracts\Dto\UnitSummary;
use Afree\Catalog\Contracts\Services\ProductQuery;
use Afree\Catalog\Contracts\Services\UnitQuery;
use Afree\Inventory\Domain\InvalidProductForInventoryException;
use Afree\Inventory\Domain\Quantity;
use Illuminate\Support\Str;

final class CatalogProductValidator
{
    public function __construct(
        private readonly ProductQuery $products,
        private readonly UnitQuery $units,
    ) {}

    /**
     * Valide qu'un article existe dans le catalogue de l'entreprise active,
     * n'est pas archivé et est de type stockable.
     *
     * @return array{product: ProductSummary, unit: ?UnitSummary, allowedDecimals: int}
     */
    public function requireActiveStockable(string $organizationId, string $productId): array
    {
        if (!Str::isUuid($organizationId) || !Str::isUuid($productId)) {
            throw InvalidProductForInventoryException::notFound();
        }

        $active = $this->products->findActive($organizationId, $productId);
        if ($active === null) {
            $historical = $this->products->findHistorical($organizationId, $productId);
            if ($historical !== null && $historical->archived) {
                throw InvalidProductForInventoryException::archived();
            }

            throw InvalidProductForInventoryException::notFound();
        }

        if (!$active->isStockable()) {
            throw InvalidProductForInventoryException::notStockable();
        }

        $unit = $this->units->findUnit($organizationId, $active->unitId);

        return [
            'product' => $active,
            'unit' => $unit,
            'allowedDecimals' => Quantity::allowedDecimalsForUnit($unit),
        ];
    }
}
