<?php

declare(strict_types=1);

namespace Afree\Inventory\Application;

use Afree\Catalog\Contracts\Dto\ProductSummary;
use Afree\Catalog\Contracts\Services\ProductQuery;
use Afree\Inventory\Security\InventoryGate;
use Illuminate\Support\Str;

final readonly class InitialStockProduct
{
    public function __construct(private ProductQuery $products, private InventoryGate $gate) {}

    public function find(mixed $id, string $organizationId, int $userId): ?ProductSummary
    {
        if ($id === null) {
            return null;
        }
        abort_unless($this->gate->allows($userId, $organizationId, 'inventory.movement.create'), 403);
        abort_unless(is_string($id) && Str::isUuid($id), 404);
        $product = $this->products->findActive($organizationId, $id);
        abort_unless($product?->isStockable(), 404);

        return $product;
    }
}
