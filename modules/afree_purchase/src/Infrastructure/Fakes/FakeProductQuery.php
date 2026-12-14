<?php

declare(strict_types=1);

namespace Afree\Purchase\Infrastructure\Fakes;

use Afree\Purchase\Contracts\Dto\ProductRecord;
use Afree\Purchase\Contracts\Services\ProductQuery;

final class FakeProductQuery implements ProductQuery
{
    /**
     * @var array<string, array<string, ProductRecord>>
     */
    private array $productsByOrg = [];

    public function seed(string $organizationId, ProductRecord $product): void
    {
        $this->productsByOrg[$organizationId][$product->id] = $product;
    }

    public function findById(string $organizationId, string $productId): ?ProductRecord
    {
        return $this->productsByOrg[$organizationId][$productId] ?? null;
    }

    public function search(string $organizationId, ?string $query = null): array
    {
        $items = array_values($this->productsByOrg[$organizationId] ?? []);
        $needle = $query !== null ? mb_strtolower(trim($query)) : '';

        if ($needle === '') {
            return $items;
        }

        return array_values(array_filter(
            $items,
            static fn (ProductRecord $product): bool => str_contains(mb_strtolower($product->sku), $needle)
                || str_contains(mb_strtolower($product->label), $needle)
                || str_contains(mb_strtolower($product->id), $needle)
        ));
    }
}
