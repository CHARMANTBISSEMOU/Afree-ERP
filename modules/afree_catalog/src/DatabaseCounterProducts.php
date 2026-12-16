<?php

declare(strict_types=1);

namespace Afree\Catalog;

use Afree\Catalog\Contracts\Dto\CounterProduct;
use Afree\Catalog\Contracts\Services\CounterProductQuery;
use Afree\Catalog\Domain\Decimal;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class DatabaseCounterProducts implements CounterProductQuery
{
    private const PAGE_SIZE = 48;

    public function find(string $organizationId, string $productId): ?CounterProduct
    {
        if (! Str::isUuid($organizationId) || ! Str::isUuid($productId)) {
            return null;
        }
        $row = $this->activeProducts($organizationId)->where('catalog_products.id', $productId)->first();

        return $row === null ? null : $this->product($row);
    }

    public function categories(string $organizationId): array
    {
        if (! Str::isUuid($organizationId)) {
            return [];
        }

        return CatalogQueries::table($organizationId, 'categories')->orderBy('name')->orderBy('id')
            ->get(['id', 'name'])->map(static fn (object $row): array => ['id' => $row->id, 'name' => $row->name])->all();
    }

    public function page(
        string $organizationId, string $currency, bool $wholePrices, ?string $categoryId, string $search, int $page,
    ): array {
        if (! Str::isUuid($organizationId) || ($categoryId !== null && $categoryId !== 'uncategorized' && ! Str::isUuid($categoryId))) {
            return ['items' => [], 'has_more' => false];
        }
        $query = $this->activeProducts($organizationId)->where('catalog_products.currency', $currency)
            ->whereBetween('catalog_products.standard_price', [0, 1000000000])
            ->whereRaw('COALESCE(counter_tax.rate, 0) BETWEEN 0 AND 100');
        if ($wholePrices) {
            $query->whereRaw('catalog_products.standard_price = CAST(catalog_products.standard_price AS BIGINT)');
        }
        if ($categoryId === 'uncategorized') {
            $query->whereNull('catalog_products.category_id');
        } elseif ($categoryId !== null) {
            $query->where('catalog_products.category_id', $categoryId);
        }
        if ($search !== '') {
            $pattern = '%'.strtr(mb_strtolower($search), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(static fn (Builder $q): Builder => $q
                ->whereRaw("LOWER(catalog_products.name) LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereRaw("LOWER(catalog_products.sku) LIKE ? ESCAPE '!'", [$pattern]));
        }
        $rows = $query->orderBy('catalog_products.name')->orderBy('catalog_products.id')
            ->offset((max(1, $page) - 1) * self::PAGE_SIZE)->limit(self::PAGE_SIZE + 1)->get();

        return [
            'items' => $rows->take(self::PAGE_SIZE)->map($this->product(...))->all(),
            'has_more' => $rows->count() > self::PAGE_SIZE,
        ];
    }

    private function activeProducts(string $organizationId): Builder
    {
        return DB::table('catalog_products')->where('catalog_products.organization_id', $organizationId)->whereNull('catalog_products.archived_at')
            ->leftJoin('catalog_tax_rates as counter_tax', static fn (JoinClause $join): JoinClause => $join
                ->on('counter_tax.organization_id', '=', 'catalog_products.organization_id')
                ->on('counter_tax.id', '=', 'catalog_products.tax_rate_id'))
            ->select(['catalog_products.id', 'catalog_products.sku', 'catalog_products.name',
                'catalog_products.category_id', 'catalog_products.standard_price', 'catalog_products.currency',
                'counter_tax.rate as tax_rate']);
    }

    private function product(object $row): CounterProduct
    {
        return new CounterProduct(
            $row->id, $row->sku, $row->name, $row->category_id,
            Decimal::format((string) $row->standard_price, 2),
            Decimal::format((string) ($row->tax_rate ?? '0'), 3),
            $row->currency,
        );
    }
}
