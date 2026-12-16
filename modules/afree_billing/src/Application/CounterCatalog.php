<?php

declare(strict_types=1);

namespace Afree\Billing\Application;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Billing\Contracts\Exceptions\BillingException;
use Afree\Billing\Domain\Money;
use Afree\Catalog\Contracts\Dto\CounterProduct;
use Afree\Catalog\Contracts\Services\CounterProductQuery;
use Afree\Organisation\Contracts\Services\OrganizationProfileQuery;

final class CounterCatalog
{
    public function isActive(string $organization): bool
    {
        return app()->bound(CounterProductQuery::class)
            && in_array('afree_catalog', app(ModuleLifecycle::class)->activeModuleIds($organization), true);
    }

    public function currency(string $organization): string
    {
        $currency = (string) config('billing.default_currency', 'XAF');
        if (app()->bound(OrganizationProfileQuery::class)) {
            $currency = app(OrganizationProfileQuery::class)->currencyFor($organization, $currency);
        }

        return Money::normalizeCurrency($currency);
    }

    public function find(string $organization, string $id, string $currency): ?array
    {
        if (! app()->bound(CounterProductQuery::class)) {
            return null;
        }
        $product = app(CounterProductQuery::class)->find($organization, $id);

        return $product === null ? null : $this->display($product, $currency);
    }

    public function list(string $organization, ?string $category, string $search, int $page): array
    {
        $catalog = app(CounterProductQuery::class);
        $currency = $this->currency($organization);
        $products = $catalog->page($organization, $currency, Money::precision($currency) === 0, $category, $search, $page);

        return [
            'data' => array_map(fn (CounterProduct $product): array => $this->display($product, $currency), $products['items']),
            'categories' => $catalog->categories($organization),
            'meta' => ['page' => $page, 'has_more' => $products['has_more']],
        ];
    }

    private function display(CounterProduct $product, string $currency): array
    {
        if ($product->currency !== $currency) {
            throw BillingException::invalid('Cet article est tarifé en '.$product->currency.', mais la facture est en '.$currency.'.');
        }
        try {
            $minor = Money::parseToMinorUnits($product->unitPrice, $currency);
        } catch (BillingException) {
            throw BillingException::invalid('Le prix Catalogue de cet article ne peut pas être facturé dans cette devise.');
        }
        $rateThousandths = (int) str_replace('.', '', $product->taxRate);
        if ($minor < 0 || $minor > 1000000000 * (10 ** Money::precision($currency))
            || $rateThousandths < 0 || $rateThousandths > 100000) {
            throw BillingException::invalid('Le prix ou la taxe de cet article dépasse les limites de la facturation.');
        }

        return [
            'id' => $product->id, 'sku' => $product->sku, 'name' => $product->name,
            'category_id' => $product->categoryId,
            'unit_price' => Money::toDecimalString($minor, $currency), 'tax_rate' => $product->taxRate,
            'currency' => $currency,
        ];
    }
}
