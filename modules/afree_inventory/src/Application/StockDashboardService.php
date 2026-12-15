<?php

declare(strict_types=1);

namespace Afree\Inventory\Application;

use Afree\Catalog\Contracts\Services\PriceResolver;
use Afree\Catalog\Contracts\Services\ProductQuery;
use Afree\Catalog\Contracts\Services\UnitQuery;
use Afree\Inventory\Domain\Quantity;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Tableau de bord du stock : quantités par type d'article et valeur (FCFA) de chaque dépôt.
 *
 * Les noms, types et prix viennent du Catalogue par ses contrats publics
 * (ProductQuery, UnitQuery, PriceResolver) : aucune table du Catalogue n'est lue ici.
 * Valeur d'une ligne = quantité physique × prix unitaire HT du Catalogue.
 */
final class StockDashboardService
{
    public const TYPE_LABELS = [
        'stockable' => 'Stockable',
        'consumable' => 'Consommable',
        'service' => 'Service',
    ];

    public function __construct(
        private readonly ProductQuery $products,
        private readonly UnitQuery $units,
        private readonly PriceResolver $prices,
        private readonly CatalogLinks $catalog,
    ) {}

    /**
     * @return array{
     *   currency: string,
     *   totals: array<string, mixed>,
     *   by_type: list<array<string, mixed>>,
     *   by_warehouse: list<array<string, mixed>>,
     *   top_products: list<array<string, mixed>>
     * }
     */
    public function summary(string $organizationId): array
    {
        $rows = DB::table('inventory_stock_levels as l')
            ->join('inventory_warehouses as w', function ($join): void {
                $join->on('w.id', '=', 'l.warehouse_id')
                    ->on('w.organization_id', '=', 'l.organization_id');
            })
            ->where('l.organization_id', $organizationId)
            ->orderBy('w.is_default', 'desc')
            ->orderBy('w.name')
            ->get([
                'l.product_id', 'l.warehouse_id', 'l.physical_qty', 'l.reserved_qty', 'l.alert_threshold',
                'w.code as warehouse_code', 'w.name as warehouse_name', 'w.status as warehouse_status',
            ]);

        $now = new DateTimeImmutable();
        $productCache = [];
        $unitCache = [];
        $priceCache = [];
        $currency = 'XAF';

        $byType = [];
        $byWarehouse = [];
        $byProduct = [];
        $totals = [
            'value_cents' => 0,
            'product_ids' => [],
            'warehouse_ids' => [],
            'low_stock_lines' => 0,
            'out_of_stock_lines' => 0,
            'unpriced_product_ids' => [],
        ];

        foreach ($rows as $row) {
            $productId = (string) $row->product_id;
            $product = $productCache[$productId] ??= $this->products->findHistorical($organizationId, $productId);
            $type = $product?->type ?? 'stockable';

            if (!array_key_exists($productId, $priceCache)) {
                $price = $this->prices->resolve($organizationId, $productId, '1', $now);
                $priceCache[$productId] = $price === null ? null : self::toCents($price->unitPriceExclTax);
                if ($price !== null && $price->currency !== '') {
                    $currency = $price->currency;
                }
            }
            $priceCents = $priceCache[$productId];

            $unit = null;
            if ($product !== null) {
                $unit = $unitCache[$product->unitId] ??= $this->units->findUnit($organizationId, $product->unitId);
            }
            $decimals = Quantity::allowedDecimalsForUnit($unit);

            $physical = Quantity::fromDatabase($row->physical_qty);
            $reserved = Quantity::fromDatabase($row->reserved_qty);
            $available = $physical->availableAfterReserving($reserved);
            $threshold = $row->alert_threshold !== null ? Quantity::fromDatabase($row->alert_threshold) : null;
            $low = $threshold !== null && $available->isLessThanOrEqual($threshold);
            $out = !$available->isPositive();

            // milli-unités × centimes / 1000 = centimes (entiers, sans erreur d'arrondi flottant).
            $valueCents = $priceCents === null ? 0 : intdiv($physical->milliUnits * $priceCents + 500, 1000);

            $totals['value_cents'] += $valueCents;
            $totals['product_ids'][$productId] = true;
            $totals['warehouse_ids'][$row->warehouse_id] = true;
            $totals['low_stock_lines'] += $low ? 1 : 0;
            $totals['out_of_stock_lines'] += $out ? 1 : 0;
            if ($priceCents === null && $physical->isPositive()) {
                $totals['unpriced_product_ids'][$productId] = true;
            }

            $t = &$byType[$type];
            $t ??= ['type' => $type, 'label' => self::TYPE_LABELS[$type] ?? ucfirst($type), 'product_ids' => [],
                'physical' => Quantity::zero(), 'available' => Quantity::zero(), 'value_cents' => 0, 'low' => 0];
            $t['product_ids'][$productId] = true;
            $t['physical'] = $t['physical']->add($physical);
            $t['available'] = $t['available']->add($available);
            $t['value_cents'] += $valueCents;
            $t['low'] += $low ? 1 : 0;
            unset($t);

            $w = &$byWarehouse[$row->warehouse_id];
            $w ??= ['id' => (string) $row->warehouse_id, 'code' => $row->warehouse_code, 'name' => $row->warehouse_name,
                'status' => $row->warehouse_status, 'product_ids' => [], 'physical' => Quantity::zero(),
                'value_cents' => 0, 'low' => 0, 'out' => 0];
            if ($physical->isPositive()) {
                $w['product_ids'][$productId] = true;
            }
            $w['physical'] = $w['physical']->add($physical);
            $w['value_cents'] += $valueCents;
            $w['low'] += $low ? 1 : 0;
            $w['out'] += $out ? 1 : 0;
            unset($w);

            $p = &$byProduct[$productId];
            $p ??= ['id' => $productId, 'sku' => $product?->sku ?? '—', 'name' => $product?->name ?? 'Article inconnu',
                'type_label' => self::TYPE_LABELS[$type] ?? ucfirst($type), 'unit_code' => $unit?->code ?? '—',
                'decimals' => $decimals, 'physical' => Quantity::zero(), 'value_cents' => 0, 'price_cents' => $priceCents];
            $p['physical'] = $p['physical']->add($physical);
            $p['value_cents'] += $valueCents;
            unset($p);
        }

        $typeRows = [];
        foreach ($byType as $t) {
            $typeRows[] = [
                'type' => $t['type'],
                'label' => $t['label'],
                'products' => count($t['product_ids']),
                'physical_display' => $t['physical']->display(),
                'available_display' => $t['available']->display(),
                'value_cents' => $t['value_cents'],
                'value_display' => self::money($t['value_cents'], $currency),
                'low_stock_lines' => $t['low'],
            ];
        }

        $warehouseRows = [];
        foreach ($byWarehouse as $w) {
            $warehouseRows[] = [
                'id' => $w['id'],
                'code' => $w['code'],
                'name' => $w['name'],
                'status' => $w['status'],
                'products' => count($w['product_ids']),
                'physical_display' => $w['physical']->display(),
                'value_cents' => $w['value_cents'],
                'value_display' => self::money($w['value_cents'], $currency),
                'share_percent' => $totals['value_cents'] > 0 ? (int) round($w['value_cents'] * 100 / $totals['value_cents']) : 0,
                'low_stock_lines' => $w['low'],
                'out_of_stock_lines' => $w['out'],
            ];
        }
        usort($warehouseRows, static fn (array $a, array $b): int => $b['value_cents'] <=> $a['value_cents']);

        $productRows = array_values(array_filter($byProduct, static fn (array $p): bool => $p['physical']->isPositive()));
        usort($productRows, static fn (array $a, array $b): int => $b['value_cents'] <=> $a['value_cents']);
        $productRows = array_map(fn (array $p): array => [
            'id' => $p['id'],
            'sku' => $p['sku'],
            'name' => $p['name'],
            'type_label' => $p['type_label'],
            'quantity_display' => $p['physical']->display($p['decimals']).' '.$p['unit_code'],
            'unit_price_display' => $p['price_cents'] === null ? null : self::money($p['price_cents'], $currency),
            'value_display' => self::money($p['value_cents'], $currency),
            'image_url' => $this->catalog->imageUrl($p['id']),
            'product_page_url' => $this->catalog->productUrl($p['id']),
        ], array_slice($productRows, 0, 5));

        return [
            'currency' => $currency,
            'totals' => [
                'value_cents' => $totals['value_cents'],
                'value_display' => self::money($totals['value_cents'], $currency),
                'products' => count($totals['product_ids']),
                'warehouses' => count($totals['warehouse_ids']),
                'low_stock_lines' => $totals['low_stock_lines'],
                'out_of_stock_lines' => $totals['out_of_stock_lines'],
                'unpriced_products' => count($totals['unpriced_product_ids']),
            ],
            'by_type' => $typeRows,
            'by_warehouse' => $warehouseRows,
            'top_products' => $productRows,
        ];
    }

    /** "1250.5" → 125050 centimes. */
    public static function toCents(string $amount): int
    {
        $amount = trim($amount);
        if (!preg_match('/^(\d+)(?:\.(\d{1,}))?$/D', $amount, $m)) {
            return 0;
        }

        return ((int) $m[1]) * 100 + (int) str_pad(substr($m[2] ?? '', 0, 2), 2, '0');
    }

    /** Montant lisible : le franc CFA (XAF/XOF) s'affiche sans décimales, « 12 500 FCFA ». */
    public static function money(int $cents, string $currency): string
    {
        if (in_array($currency, ['XAF', 'XOF'], true)) {
            return number_format(intdiv($cents + 50, 100), 0, ',', "\u{202F}").' FCFA';
        }

        return number_format($cents / 100, 2, ',', "\u{202F}").' '.$currency;
    }
}
