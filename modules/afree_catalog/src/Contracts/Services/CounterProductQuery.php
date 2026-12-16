<?php

declare(strict_types=1);

namespace Afree\Catalog\Contracts\Services;

use Afree\Catalog\Contracts\Dto\CounterProduct;

interface CounterProductQuery
{
    public function find(string $organizationId, string $productId): ?CounterProduct;

    /** @return list<array{id: string, name: string}> */
    public function categories(string $organizationId): array;

    /**
     * @return array{items: list<CounterProduct>, has_more: bool}
     * $categoryId is null for all products; "uncategorized" selects products without a category.
     */
    public function page(
        string $organizationId, string $currency, bool $wholePrices, ?string $categoryId, string $search, int $page,
    ): array;
}
