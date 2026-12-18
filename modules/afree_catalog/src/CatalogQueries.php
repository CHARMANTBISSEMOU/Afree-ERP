<?php
declare(strict_types=1);

namespace Afree\Catalog;

use Afree\Catalog\Contracts\Dto\{ApplicablePrice, ProductSummary, TaxRateSummary, UnitSummary};
use Afree\Catalog\Contracts\Services\{BarcodeProductQuery, ProductQuery, PriceResolver, TaxRateQuery, UnitQuery};
use Afree\Catalog\Domain\Decimal;
use DateTimeImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class CatalogQueries implements ProductQuery, BarcodeProductQuery, PriceResolver, TaxRateQuery, UnitQuery
{
    public static function table(string $organizationId, string $resource): Builder
    {
        return DB::table('catalog_'.$resource)->where('organization_id', $organizationId);
    }

    public static function sku(string $sku): string
    {
        return mb_strtoupper(trim($sku), 'UTF-8');
    }

    public static function search(Builder $query, string $search): Builder
    {
        $pattern = '%'.strtr(mb_strtolower($search), ['!'=>'!!', '%'=>'!%', '_'=>'!_']).'%';
        return $query->where(function (Builder $group) use ($search, $pattern): void {
            $group->where('barcode', $search)
                ->orWhereRaw("LOWER(name) LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereRaw("LOWER(sku) LIKE ? ESCAPE '!'", [$pattern]);
        });
    }

    public function findActive(string $organizationId, string $productId): ?ProductSummary
    {
        return $this->product($organizationId, $productId, false);
    }

    public function findHistorical(string $organizationId, string $productId): ?ProductSummary
    {
        return $this->product($organizationId, $productId, true);
    }

    private function product(string $org, string $id, bool $historical): ?ProductSummary
    {
        if (!Str::isUuid($org) || !Str::isUuid($id)) {
            return null;
        }
        $query = self::table($org, 'products')->where('id', $id);
        if (!$historical) {
            $query->whereNull('archived_at');
        }
        $row = $query->first();
        return $row ? self::summary($row) : null;
    }

    public function findActiveBySku(string $organizationId, string $sku): ?ProductSummary
    {
        if (!Str::isUuid($organizationId)) {
            return null;
        }
        $row = self::table($organizationId, 'products')->whereNull('archived_at')->where('sku', self::sku($sku))->first();
        return $row ? self::summary($row) : null;
    }

    public function findActiveByBarcode(string $organizationId, string $barcode): ?ProductSummary
    {
        $barcode = trim($barcode);
        if (! Str::isUuid($organizationId) || $barcode === '' || mb_strlen($barcode) > 80) {
            return null;
        }

        $row = self::table($organizationId, 'products')->whereNull('archived_at')->where('barcode', $barcode)->first();

        return $row ? self::summary($row) : null;
    }

    /** @return list<ProductSummary> */
    public function searchActive(string $organizationId, string $search, int $limit = 20): array
    {
        if (!Str::isUuid($organizationId)) {
            return [];
        }
        return self::search(self::table($organizationId, 'products')->whereNull('archived_at'), trim($search))
            ->orderBy('name')->orderBy('id')->limit(max(0, min($limit, 100)))
            ->get()->map(self::summary(...))->all();
    }

    private static function summary(object $row): ProductSummary
    {
        return new ProductSummary($row->id, $row->sku, $row->name, $row->type, $row->unit_id, $row->barcode, $row->archived_at !== null);
    }

    public function findTaxRate(string $organizationId, string $taxRateId): ?TaxRateSummary
    {
        if (!Str::isUuid($organizationId) || !Str::isUuid($taxRateId)) {
            return null;
        }
        $row = self::table($organizationId, 'tax_rates')->where('id', $taxRateId)->first();
        return $row ? new TaxRateSummary($row->id, $row->name, Decimal::format((string)$row->rate, 3)) : null;
    }

    public function findUnit(string $organizationId, string $unitId): ?UnitSummary
    {
        if (!Str::isUuid($organizationId) || !Str::isUuid($unitId)) {
            return null;
        }
        $row = self::table($organizationId, 'units')->where('id', $unitId)->first();
        return $row ? new UnitSummary($row->id, $row->code, $row->name) : null;
    }

    public function resolve(string $organizationId, string $productId, string $quantity, DateTimeImmutable $date, ?string $customerId = null): ?ApplicablePrice
    {
        if (!preg_match('/^\d{1,9}(?:\.\d{1,3})?$/D', $quantity) || Decimal::units($quantity, 3) === 0) {
            throw new InvalidArgumentException('La quantité doit être strictement positive.');
        }
        if (!Str::isUuid($organizationId) || !Str::isUuid($productId)) {
            return null;
        }

        $day = $date->format('Y-m-d');
        $rules = DB::table('catalog_price_list_items as item')
            ->join('catalog_price_lists as list', function ($join): void {
                $join->on('list.id', '=', 'item.price_list_id')->on('list.organization_id', '=', 'item.organization_id');
            })
            ->where('item.organization_id', $organizationId)->where('item.product_id', $productId)
            ->where('item.min_qty', '<=', $quantity)
            ->where(fn(Builder $q) => $q->whereNull('item.starts_on')->orWhere('item.starts_on', '<=', $day))
            ->where(fn(Builder $q) => $q->whereNull('item.ends_on')->orWhere('item.ends_on', '>=', $day))
            ->where(function (Builder $query) use ($customerId): void {
                $query->whereNull('item.customer_id');
                if ($customerId !== null) {
                    $query->orWhere('item.customer_id', $customerId);
                }
            })
            ->orderByRaw('CASE WHEN item.customer_id IS NULL THEN 1 ELSE 0 END')
            ->orderByDesc('list.priority')->orderByDesc('item.min_qty')->orderBy('list.id')->orderBy('item.id');

        $product = self::table($organizationId, 'products')
            ->where('id', $productId)->whereNull('archived_at')
            ->addSelect('catalog_products.*')
            ->selectSub((clone $rules)->select('item.unit_price')->limit(1), 'rule_price')
            ->selectSub((clone $rules)->select('item.price_list_id')->limit(1), 'rule_list')
            ->selectSub((clone $rules)->select('item.id')->limit(1), 'rule_id')
            ->selectSub(DB::table('catalog_tax_rates')->select('rate')
                ->whereColumn('catalog_tax_rates.organization_id', 'catalog_products.organization_id')
                ->whereColumn('catalog_tax_rates.id', 'catalog_products.tax_rate_id'), 'applied_rate')
            ->first();

        if (!$product) {
            return null;
        }

        $amount = Decimal::format((string)($product->rule_price ?? $product->standard_price), 2);
        $rate = Decimal::format((string)($product->applied_rate ?? '0'), 3);
        $tax = Decimal::tax($amount, $rate);
        return new ApplicablePrice($amount, $product->currency, $rate, Decimal::includingTax($amount, $rate, $product->currency),
            $product->rule_id ? 'price_list' : 'standard', $product->rule_list, $tax, $product->rule_id);
    }
}
