<?php

declare(strict_types=1);

namespace Afree\Sales\Tests\Support;

use Afree\Catalog\Contracts\Dto\ProductSummary;
use Afree\Catalog\Contracts\Services\ProductQuery;

/** Double de test local : respecte les règles du contrat (organisation, archivé). */
final class FakeProducts implements ProductQuery
{
    /** @var array<string, ProductSummary> */
    public array $items = [];

    public function add(string $org, ProductSummary $p): void
    {
        $this->items[$org.'/'.$p->id] = $p;
    }

    public function findActive(string $organizationId, string $productId): ?ProductSummary
    {
        $p = $this->items[$organizationId.'/'.$productId] ?? null;

        return $p !== null && ! $p->archived ? $p : null;
    }

    public function findHistorical(string $organizationId, string $productId): ?ProductSummary
    {
        return $this->items[$organizationId.'/'.$productId] ?? null;
    }

    public function findActiveBySku(string $organizationId, string $sku): ?ProductSummary
    {
        foreach ($this->items as $key => $p) {
            if (str_starts_with($key, $organizationId.'/') && $p->sku === $sku && ! $p->archived) {
                return $p;
            }
        }

        return null;
    }

    public function searchActive(string $organizationId, string $search, int $limit = 20): array
    {
        return [];
    }
}
