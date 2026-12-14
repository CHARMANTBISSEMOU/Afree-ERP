<?php

declare(strict_types=1);

namespace Afree\Purchase\Application;

use Afree\Catalog\Contracts\Dto\ProductSummary;
use Afree\Catalog\Contracts\Services\ProductQuery;
use Afree\Catalog\Contracts\Services\UnitQuery;
use Afree\Partners\Contracts\Exceptions\PartnerArchived;
use Afree\Partners\Contracts\Exceptions\PartnerNotFound;
use Afree\Partners\Contracts\Services\SupplierQuery;
use Afree\Purchase\Domain\MoneyCalculator;
use Afree\Purchase\Domain\PurchaseDomainException;
use Afree\Purchase\Infrastructure\Models\PurchaseQuoteRequest;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

final readonly class PurchaseQuoteRequests
{
    public function __construct(
        private SupplierQuery $suppliers,
        private ProductQuery $products,
        private UnitQuery $units,
        private PurchaseOrderService $orders,
    ) {}

    public function list(string $org): LengthAwarePaginator
    {
        return PurchaseQuoteRequest::query()->where('organization_id', $org)
            ->latest()->orderByDesc('id')->paginate((int) config('purchase.per_page'));
    }

    public function create(string $org, array $data, int $actor): PurchaseQuoteRequest
    {
        $suppliers = [];
        foreach ($data['supplier_ids'] as $id) {
            try {
                $supplier = $this->suppliers->requireActive($org, strtolower($id));
            } catch (PartnerNotFound|PartnerArchived) {
                throw new PurchaseDomainException('purchase.quote_supplier_unavailable', 'Fournisseur actif introuvable dans cette organisation.');
            }
            $suppliers[$supplier->id] = $supplier->name;
        }

        $lines = [];
        foreach ($data['lines'] as $input) {
            $product = $this->product($org, $input['product_id']);
            $unit = $this->units->findUnit($org, $product->unitId);
            $quantity = MoneyCalculator::format($input['quantity'], 3);
            if ($unit === null || bccomp($quantity, '0', 3) <= 0) {
                throw new PurchaseDomainException('purchase.quote_invalid_quantity', 'Indiquez une quantité positive pour un article doté d’une unité Catalogue.');
            }
            $lines[$product->id] = [
                'sku' => $product->sku,
                'name' => $product->name,
                'unit_id' => $unit->id,
                'unit_code' => $unit->code,
                'quantity' => $quantity,
            ];
        }

        return PurchaseQuoteRequest::create([
            'organization_id' => $org,
            'title' => $data['title'],
            'currency' => strtoupper($data['currency']),
            'suppliers' => $suppliers,
            'lines' => $lines,
            'offers' => [],
            'created_by' => $actor,
        ]);
    }

    public function find(string $org, string $id, bool $lock = false): PurchaseQuoteRequest
    {
        $query = PurchaseQuoteRequest::query()->where('organization_id', $org)->whereKey(strtolower($id));
        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->first() ?? throw new PurchaseDomainException(
            'purchase.quote_not_found', 'Demande de prix introuvable dans cette organisation.', 404,
        );
    }

    public function recordOffer(string $org, string $id, string $supplier, array $data, int $actor): PurchaseQuoteRequest
    {
        $supplier = strtolower($supplier);

        return DB::transaction(function () use ($org, $id, $supplier, $data, $actor): PurchaseQuoteRequest {
            $quote = $this->find($org, $id, lock: true);
            $this->requireInvited($quote, $supplier);
            if ($quote->purchase_order_id !== null) {
                throw new PurchaseDomainException('purchase.quote_converted', 'Cette demande a déjà été convertie.', 409);
            }

            $prices = array_change_key_case(array_column($data['lines'], null, 'product_id'));
            if (count($prices) !== count($quote->lines) || array_diff_key($quote->lines, $prices) !== []) {
                throw new PurchaseDomainException('purchase.quote_incomplete_offer', 'Renseignez un prix pour chaque article de la demande.');
            }

            $total = '0.00';
            foreach ($quote->lines as $productId => $line) {
                $price = MoneyCalculator::format($prices[$productId]['unit_price']);
                $tax = MoneyCalculator::format($prices[$productId]['tax_rate'] ?? '0', 4);
                $totals = MoneyCalculator::lineTotals($line['quantity'], $price, $tax);
                $total = bcadd($total, $totals['incl_tax'], 2);
                $prices[$productId] = ['unit_price' => $price, 'tax_rate' => $tax];
            }
            if (bccomp($total, '999999999999.99', 2) > 0) {
                throw new PurchaseDomainException('purchase.quote_total_too_large', 'Le total dépasse le montant autorisé pour une commande.');
            }

            $offers = $quote->offers;
            $offers[$supplier] = [
                'prices' => $prices,
                'total_incl_tax' => $total,
                'supplier_reference' => $data['supplier_reference'] ?? null,
                'recorded_at' => now()->toIso8601String(),
                'recorded_by' => $actor,
            ];
            $quote->update(['offers' => $offers]);

            return $quote;
        }, 3);
    }

    public function convert(string $org, string $id, string $supplier, int $actor): array
    {
        $supplier = strtolower($supplier);

        return DB::transaction(function () use ($org, $id, $supplier, $actor): array {
            $quote = $this->find($org, $id, lock: true);
            $this->requireInvited($quote, $supplier);
            if ($quote->purchase_order_id !== null) {
                if ($quote->selected_supplier_id !== $supplier) {
                    throw new PurchaseDomainException('purchase.quote_converted', 'Un autre fournisseur a déjà été retenu.', 409);
                }

                return ['order_id' => $quote->purchase_order_id, 'replayed' => true];
            }

            $offer = $quote->offers[$supplier] ?? throw new PurchaseDomainException(
                'purchase.quote_offer_missing', 'Enregistrez la proposition avant de la retenir.',
            );
            $lines = [];
            foreach ($quote->lines as $productId => $line) {
                $product = $this->product($org, $productId);
                $unit = $this->units->findUnit($org, $product->unitId);
                if ($unit === null || $unit->id !== $line['unit_id'] || $unit->code !== $line['unit_code']) {
                    throw new PurchaseDomainException('purchase.quote_unit_changed', 'L’unité Catalogue a changé depuis la demande.', 409);
                }

                $lines[] = [
                    'product_id' => $productId,
                    'ordered_qty' => $line['quantity'],
                    'negotiated_unit_price' => $offer['prices'][$productId]['unit_price'],
                    'tax_rate' => $offer['prices'][$productId]['tax_rate'],
                ];
            }

            $order = $this->orders->create($org, $supplier, $quote->currency, $lines, $actor);
            $quote->update(['selected_supplier_id' => $supplier, 'purchase_order_id' => $order->id]);

            return ['order_id' => $order->id, 'replayed' => false];
        }, 3);
    }

    private function product(string $org, string $id): ProductSummary
    {
        $product = $this->products->findActive($org, strtolower($id));
        if ($product === null || ! $product->isStockable()) {
            throw new PurchaseDomainException('purchase.quote_product_unavailable', 'Article stockable actif introuvable dans cette organisation.');
        }

        return $product;
    }

    private function requireInvited(PurchaseQuoteRequest $quote, string $supplier): void
    {
        if (! isset($quote->suppliers[$supplier])) {
            throw new PurchaseDomainException('purchase.quote_supplier_not_invited', 'Ce fournisseur ne figure pas dans la demande.', 404);
        }
    }
}
