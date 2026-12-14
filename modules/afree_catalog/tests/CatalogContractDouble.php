<?php
declare(strict_types=1);
namespace Afree\Catalog\Tests;

use Afree\Catalog\Contracts\Dto\{ApplicablePrice, ProductSummary, TaxRateSummary, UnitSummary};
use Afree\Catalog\Contracts\Services\{PriceResolver, ProductQuery, TaxRateQuery, UnitQuery};
use DateTimeImmutable;

final class CatalogContractDouble implements ProductQuery, PriceResolver, TaxRateQuery, UnitQuery
{
    public function __construct(private string $org, private ProductSummary $product, private UnitSummary $unit,
        private TaxRateSummary $tax, private ApplicablePrice $price, private string $day) {}

    public function findHistorical(string $organizationId, string $productId): ?ProductSummary
    {
        return $organizationId === $this->org && $productId === $this->product->id ? $this->product : null;
    }

    public function findActive(string $organizationId, string $productId): ?ProductSummary
    {
        return $this->product->archived ? null : $this->findHistorical($organizationId, $productId);
    }

    public function findActiveBySku(string $organizationId, string $sku): ?ProductSummary
    {
        return $this->product->sku === strtoupper(trim($sku)) ? $this->findActive($organizationId, $this->product->id) : null;
    }

    public function searchActive(string $organizationId, string $search, int $limit = 20): array
    {
        $product = $this->findActive($organizationId, $this->product->id);
        if (!$product || $limit < 1) {
            return [];
        }
        $query = trim($search);
        return $product->barcode === $query || stripos($product->sku, $query) !== false || stripos($product->name, $query) !== false
            ? [$product] : [];
    }

    public function resolve(string $organizationId, string $productId, string $quantity, DateTimeImmutable $date, ?string $customerId = null): ?ApplicablePrice
    {
        return $this->findActive($organizationId, $productId) && $quantity === '1' && $date->format('Y-m-d') === $this->day && $customerId === null
            ? $this->price : null;
    }

    public function findTaxRate(string $organizationId, string $taxRateId): ?TaxRateSummary
    {
        return $organizationId === $this->org && $this->tax->id === $taxRateId ? $this->tax : null;
    }

    public function findUnit(string $organizationId, string $unitId): ?UnitSummary
    {
        return $organizationId === $this->org && $this->unit->id === $unitId ? $this->unit : null;
    }
}
