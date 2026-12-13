<?php
declare(strict_types=1);
namespace Afree\Catalog\Contracts\Services;
use Afree\Catalog\Contracts\Dto\ProductSummary;

interface ProductQuery
{
    public function findActive(string $organizationId, string $productId): ?ProductSummary;
    public function findHistorical(string $organizationId, string $productId): ?ProductSummary;
    public function findActiveBySku(string $organizationId, string $sku): ?ProductSummary;
    public function searchActive(string $organizationId, string $search, int $limit = 20): array;
}
