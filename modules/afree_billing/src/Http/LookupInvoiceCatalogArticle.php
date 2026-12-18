<?php

declare(strict_types=1);

namespace Afree\Billing\Http;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Billing\Application\CounterCatalog;
use Afree\Billing\Contracts\Exceptions\BillingException;
use Afree\Billing\Domain\Money;
use Afree\Catalog\Contracts\Dto\ProductSummary;
use Afree\Catalog\Contracts\Services\BarcodeProductQuery;
use Afree\Catalog\Contracts\Services\PriceResolver;
use Afree\Catalog\Contracts\Services\ProductQuery;
use Afree\Partners\Contracts\Exceptions\PartnerArchived;
use Afree\Partners\Contracts\Exceptions\PartnerNotFound;
use Afree\Partners\Contracts\Services\CustomerQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class LookupInvoiceCatalogArticle
{
    public function __invoke(Request $request, ModuleLifecycle $modules, CounterCatalog $counter): JsonResponse
    {
        $org = $request->attributes->get('organization_id');
        abort_unless(is_string($org), 403);
        abort_unless(in_array('afree_catalog', $modules->activeModuleIds($org), true)
            && app()->bound(ProductQuery::class) && app()->bound(BarcodeProductQuery::class)
            && app()->bound(PriceResolver::class), 404, 'Le Catalogue n’est pas actif.');
        $data = $request->validate([
            'code' => ['nullable', 'string', 'max:80'],
            'counter' => ['nullable', 'boolean'],
            'product_id' => ['nullable', 'uuid'],
            'search' => ['nullable', 'string', 'max:80'],
            'customer_id' => ['nullable', 'uuid'],
            'quantity' => ['nullable', 'numeric', 'gt:0', 'max:1000000', 'regex:/^\d{1,7}(?:\.\d{1,3})?$/D'],
        ]);
        $products = app(ProductQuery::class);
        if ($request->has('search') && empty($data['code']) && empty($data['product_id'])) {
            return $this->result(array_map($this->identity(...), $products->searchActive($org, (string) ($data['search'] ?? ''), 50)));
        }

        $code = trim((string) ($data['code'] ?? ''));
        if ($code === '' && ! isset($data['product_id'])) {
            throw ValidationException::withMessages(['code' => 'Scannez un code-barres ou choisissez un article.']);
        }
        // A scanner must prefer an exact barcode over a coinciding internal reference.
        $product = $code !== ''
            ? (app(BarcodeProductQuery::class)->findActiveByBarcode($org, $code) ?? $products->findActiveBySku($org, $code))
            : $products->findActive($org, $data['product_id']);
        abort_if($product === null, 404, 'Aucun article actif ne correspond à ce code dans votre Catalogue.');

        if ($request->boolean('counter')) {
            abort_unless($counter->isActive($org), 404, 'Le Catalogue n’est pas actif.');
            try {
                $item = $counter->find($org, $product->id, $counter->currency($org));
            } catch (BillingException $e) {
                abort(422, $e->getMessage());
            }
            abort_if($item === null, 404, 'Aucun article actif ne correspond à ce code dans votre Catalogue.');

            return $this->result($item);
        }

        $customer = $data['customer_id'] ?? null;
        if ($customer !== null) {
            try {
                app(CustomerQuery::class)->requireActive($org, $customer);
            } catch (PartnerArchived | PartnerNotFound) {
                throw ValidationException::withMessages(['customer_id' => 'Choisissez un client actif de cette organisation.']);
            }
        }
        $price = app(PriceResolver::class)->resolve($org, $product->id, (string) ($data['quantity'] ?? '1'), now()->toDateTimeImmutable(), $customer);
        $currency = $counter->currency($org);
        abort_if($price === null, 422, 'Le Catalogue ne fournit pas de tarif pour cet article.');
        abort_if($price->currency !== $currency, 422, 'Cet article est tarifé en '.$price->currency.', mais la facture est en '.$currency.'.');
        $value = Money::toDecimalString(Money::parseToMinorUnits($price->unitPriceExclTax, $currency), $currency);

        return $this->result($this->identity($product) + [
            'unit_price' => $value, 'tax_rate' => $price->taxRate, 'currency' => $currency,
        ]);
    }

    /** @return array{id: string, name: string, sku: string} */
    private function identity(ProductSummary $product): array
    {
        return ['id' => $product->id, 'name' => $product->name, 'sku' => $product->sku];
    }

    private function result(array $data): JsonResponse
    {
        return response()->json(['data' => $data], headers: ['Cache-Control' => 'private, no-store']);
    }
}
