<?php

declare(strict_types=1);

namespace Afree\Inventory\Application;

use Afree\Catalog\Contracts\Dto\ProductSummary;
use Afree\Catalog\Contracts\Dto\UnitSummary;
use Afree\Catalog\Contracts\Services\ProductQuery;
use Afree\Catalog\Contracts\Services\UnitQuery;
use Afree\Inventory\Contracts\Dto\WarehouseStockLevel;
use Afree\Inventory\Contracts\Events\StockLevelLow;
use Afree\Inventory\Contracts\Services\ExpectedStockProvider;
use Afree\Inventory\Domain\Quantity;
use Afree\Inventory\Infrastructure\Repositories\StockLevelStore;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class StockLevelService
{
    /** Période (en jours) utilisée pour calculer la consommation moyenne. */
    public const FORECAST_WINDOW_DAYS = 30;

    public function __construct(
        private readonly StockLevelStore $store,
        private readonly CatalogProductValidator $validator,
        private readonly ProductQuery $products,
        private readonly UnitQuery $units,
        private readonly ExpectedStockProvider $expectedStock,
    ) {}

    public function setAlertThreshold(
        string $organizationId,
        string $productId,
        string $warehouseId,
        ?string $threshold,
    ): WarehouseStockLevel {
        ['allowedDecimals' => $allowedDecimals] = $this->validator->requireActiveStockable($organizationId, $productId);

        $parsedThreshold = ($threshold !== null && trim($threshold) !== '')
            ? Quantity::parse($threshold, $allowedDecimals, allowZero: true)
            : null;

        return DB::transaction(function () use ($organizationId, $productId, $warehouseId, $parsedThreshold): WarehouseStockLevel {
            $levels = $this->store->lockOrCreate($organizationId, [[
                'product_id' => $productId,
                'warehouse_id' => $warehouseId,
            ]]);

            $row = $levels->get($warehouseId.':'.$productId);

            DB::table('inventory_stock_levels')
                ->where('organization_id', $organizationId)
                ->where('id', $row->id)
                ->update([
                    'alert_threshold' => $parsedThreshold?->toDatabase(),
                    'product_archived' => false,
                    'updated_at' => now(),
                ]);

            $warehouse = DB::table('inventory_warehouses')
                ->where('organization_id', $organizationId)
                ->where('id', $warehouseId)
                ->first();

            $physical = Quantity::fromDatabase($row->physical_qty);
            $reserved = Quantity::fromDatabase($row->reserved_qty);
            $available = $physical->availableAfterReserving($reserved);
            $lowStock = $parsedThreshold !== null && $available->isLessThanOrEqual($parsedThreshold);

            if ($lowStock) {
                event(new StockLevelLow(
                    organizationId: $organizationId,
                    productId: $productId,
                    warehouseId: $warehouseId,
                    availableQuantity: $available->toDatabase(),
                    alertThreshold: $parsedThreshold->toDatabase(),
                ));
            }

            $expectedMap = $this->expectedStock->expectedQuantitiesByProduct($organizationId, [$productId], $warehouseId);

            return new WarehouseStockLevel(
                warehouseId: $warehouseId,
                warehouseCode: $warehouse->code,
                warehouseName: $warehouse->name,
                productId: $productId,
                physicalQuantity: $physical->toDatabase(),
                reservedQuantity: $reserved->toDatabase(),
                availableQuantity: $available->toDatabase(),
                expectedQuantity: $expectedMap[$productId] ?? null,
                alertThreshold: $parsedThreshold?->toDatabase(),
                lowStock: $lowStock,
            );
        }, 3);
    }

    /**
     * @param array{
     *   q?: ?string,
     *   product?: ?string,
     *   warehouse_id?: ?string,
     *   low_stock?: bool|string|null,
     *   state?: ?string,
     *   sort?: ?string,
     *   page?: int
     * } $filters
     * @return array{paginator: LengthAwarePaginator, expectedAvailable: bool}
     */
    public function listLevels(string $organizationId, array $filters = [], int $perPage = 25): array
    {
        $query = DB::table('inventory_stock_levels as l')
            ->join('inventory_warehouses as w', function ($join): void {
                $join->on('w.id', '=', 'l.warehouse_id')
                    ->on('w.organization_id', '=', 'l.organization_id');
            })
            ->where('l.organization_id', $organizationId)
            ->select([
                'l.id',
                'l.organization_id',
                'l.product_id',
                'l.warehouse_id',
                'l.physical_qty',
                'l.reserved_qty',
                'l.alert_threshold',
                'l.product_archived',
                'l.updated_at',
                'w.code as warehouse_code',
                'w.name as warehouse_name',
                'w.status as warehouse_status',
                'w.is_default as warehouse_is_default',
            ]);

        $warehouseId = trim((string) ($filters['warehouse_id'] ?? ''));
        if ($warehouseId !== '' && Str::isUuid($warehouseId)) {
            $query->where('l.warehouse_id', $warehouseId);
        }

        $productId = trim((string) ($filters['product'] ?? ''));
        if ($productId !== '' && Str::isUuid($productId)) {
            $query->where('l.product_id', $productId);
        }

        $lowStockOnly = filter_var($filters['low_stock'] ?? false, FILTER_VALIDATE_BOOL);
        if ($lowStockOnly) {
            $query->whereNotNull('l.alert_threshold')
                ->whereRaw('(l.physical_qty - l.reserved_qty) <= l.alert_threshold');
        }

        $rows = $query
            ->orderBy('w.is_default', 'desc')
            ->orderBy('w.selection_priority')
            ->orderBy('w.name')
            ->orderBy('l.product_id')
            ->get();

        $productCache = [];
        $unitCache = [];
        $search = mb_strtolower(trim((string) ($filters['q'] ?? '')), 'UTF-8');
        $stateFilter = $filters['state'] ?? 'all';

        $items = [];
        foreach ($rows as $row) {
            $product = $productCache[$row->product_id] ??= $this->products->findHistorical($organizationId, $row->product_id);
            $archived = $product ? $product->archived : (bool) $row->product_archived;

            if ($stateFilter === 'active' && $archived) {
                continue;
            }
            if ($stateFilter === 'archived' && !$archived) {
                continue;
            }

            if ($search !== '') {
                $skuMatch = $product && str_contains(mb_strtolower($product->sku, 'UTF-8'), $search);
                $nameMatch = $product && str_contains(mb_strtolower($product->name, 'UTF-8'), $search);
                $barcodeMatch = $product && $product->barcode !== null && mb_strtolower($product->barcode, 'UTF-8') === $search;
                if (!$skuMatch && !$nameMatch && !$barcodeMatch) {
                    continue;
                }
            }

            $unit = null;
            if ($product !== null) {
                $unit = $unitCache[$product->unitId] ??= $this->units->findUnit($organizationId, $product->unitId);
            }

            $physical = Quantity::fromDatabase($row->physical_qty);
            $reserved = Quantity::fromDatabase($row->reserved_qty);
            $available = $physical->availableAfterReserving($reserved);
            $threshold = $row->alert_threshold !== null ? Quantity::fromDatabase($row->alert_threshold) : null;
            $lowStock = $threshold !== null && $available->isLessThanOrEqual($threshold);
            $allowedDecimals = Quantity::allowedDecimalsForUnit($unit);

            $items[] = [
                'id' => $row->id,
                'product_id' => $row->product_id,
                'sku' => $product?->sku ?? '—',
                'product_name' => $product?->name ?? 'Article inconnu',
                'product_type' => $product?->type ?? 'stockable',
                'archived' => $archived,
                'unit_code' => $unit?->code ?? '—',
                'unit_name' => $unit?->name ?? '—',
                'allowed_decimals' => $allowedDecimals,
                'warehouse_id' => $row->warehouse_id,
                'warehouse_code' => $row->warehouse_code,
                'warehouse_name' => $row->warehouse_name,
                'warehouse_status' => $row->warehouse_status,
                'warehouse_is_default' => (bool) $row->warehouse_is_default,
                'physical_quantity' => $physical->toDatabase(),
                'reserved_quantity' => $reserved->toDatabase(),
                'available_quantity' => $available->toDatabase(),
                'alert_threshold' => $threshold?->toDatabase(),
                'physical_display' => $physical->display($allowedDecimals),
                'reserved_display' => $reserved->display($allowedDecimals),
                'available_display' => $available->display($allowedDecimals),
                'threshold_display' => $threshold?->display($allowedDecimals),
                'low_stock' => $lowStock,
                'expected_quantity' => null,
                'expected_display' => null,
                'updated_at' => $row->updated_at,
            ];
        }

        $productIds = array_values(array_unique(array_column($items, 'product_id')));
        $expectedByProduct = $productIds !== []
            ? $this->expectedStock->expectedQuantitiesByProduct(
                $organizationId,
                $productIds,
                $warehouseId !== '' && Str::isUuid($warehouseId) ? $warehouseId : null
            )
            : [];

        $windowUsage = $this->usageOverWindowByLevel($organizationId, $productIds);

        foreach ($items as &$item) {
            $rawExpected = $expectedByProduct[$item['product_id']] ?? null;
            if ($rawExpected !== null) {
                $expectedQty = Quantity::fromDatabase($rawExpected);
                $item['expected_quantity'] = $expectedQty->toDatabase();
                $item['expected_display'] = $expectedQty->display($item['allowed_decimals']);
            }

            // Stock prévisionnel = disponible (physique − réservé) + attendu (0 tant qu'aucun module ne fournit l'attendu).
            $forecast = Quantity::fromDatabase($item['available_quantity'])
                ->add(Quantity::fromDatabase($item['expected_quantity'] ?? '0'));
            $item['forecast_quantity'] = $forecast->toDatabase();
            $item['forecast_display'] = $forecast->display($item['allowed_decimals']);
            // Faux quand aucun module ne fournit les réceptions attendues : le prévisionnel est alors le disponible seul.
            $item['forecast_includes_expected'] = $item['expected_quantity'] !== null;

            // Consommation sur la période (sorties des 30 derniers jours), en millièmes d'unité.
            $usage = $windowUsage[$item['product_id'].'|'.$item['warehouse_id']] ?? 0;
            if ($usage > 0) {
                // Moyenne par jour arrondie, pour l'affichage seulement.
                $perDay = intdiv($usage + intdiv(self::FORECAST_WINDOW_DAYS, 2), self::FORECAST_WINDOW_DAYS);
                $item['daily_usage_display'] = $perDay > 0 ? Quantity::fromMilliUnits($perDay)->display() : '< 0.001';
                // Couverture calculée avant tout arrondi : prévisionnel × jours de la période ÷ consommation de la période.
                $item['coverage_days'] = intdiv($forecast->milliUnits * self::FORECAST_WINDOW_DAYS, $usage);
            } else {
                $item['daily_usage_display'] = null;
                $item['coverage_days'] = null;
            }
        }
        unset($item);

        $sort = $filters['sort'] ?? 'product';
        usort($items, static function (array $a, array $b) use ($sort): int {
            return match ($sort) {
                'warehouse' => [$a['warehouse_name'], $a['sku']] <=> [$b['warehouse_name'], $b['sku']],
                'available_asc' => [Quantity::fromDatabase($a['available_quantity'])->milliUnits, $a['sku']]
                    <=> [Quantity::fromDatabase($b['available_quantity'])->milliUnits, $b['sku']],
                'available_desc' => [Quantity::fromDatabase($b['available_quantity'])->milliUnits, $a['sku']]
                    <=> [Quantity::fromDatabase($a['available_quantity'])->milliUnits, $b['sku']],
                'physical_desc' => [Quantity::fromDatabase($b['physical_quantity'])->milliUnits, $a['sku']]
                    <=> [Quantity::fromDatabase($a['physical_quantity'])->milliUnits, $b['sku']],
                default => [$a['product_name'], $a['sku'], $a['warehouse_name']]
                    <=> [$b['product_name'], $b['sku'], $b['warehouse_name']],
            };
        });

        $page = max(1, (int) ($filters['page'] ?? LengthAwarePaginator::resolveCurrentPage()));
        $total = count($items);
        $slice = array_slice($items, ($page - 1) * $perPage, $perPage);

        $paginator = new LengthAwarePaginator(
            $slice,
            $total,
            $perPage,
            $page,
            [
                'path' => LengthAwarePaginator::resolveCurrentPath(),
                'query' => request()->query(),
            ]
        );

        return [
            'paginator' => $paginator,
            'expectedAvailable' => $expectedByProduct !== [],
        ];
    }

    /**
     * Consommation totale, par article et entrepôt, sur les FORECAST_WINDOW_DAYS derniers jours.
     * On compte ce qui sort vraiment : sorties (dont expéditions des réservations), transferts sortants,
     * ajustements négatifs.
     *
     * @param list<string> $productIds
     * @return array<string, int> clé "productId|warehouseId" => millièmes d'unité sur la période
     */
    private function usageOverWindowByLevel(string $organizationId, array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }

        $rows = DB::table('inventory_movements')
            ->where('organization_id', $organizationId)
            ->whereIn('product_id', $productIds)
            ->whereIn('type', ['issue', 'transfer_out', 'adjustment_out'])
            ->where('created_at', '>=', now()->subDays(self::FORECAST_WINDOW_DAYS))
            ->groupBy('product_id', 'warehouse_id')
            ->select(['product_id', 'warehouse_id', DB::raw('SUM(quantity) as total')])
            ->get();

        $usage = [];
        foreach ($rows as $row) {
            $usage[$row->product_id.'|'.$row->warehouse_id] = Quantity::fromDatabase((string) $row->total)->milliUnits;
        }

        return $usage;
    }

    /**
     * Liste les articles stockables actifs du Catalogue pour les sélecteurs d'écran.
     *
     * @return list<array{id: string, sku: string, name: string, unit_code: string}>
     */
    public function activeStockableChoices(string $organizationId): array
    {
        $products = $this->products->searchActive($organizationId, '', 100);
        $units = [];
        $choices = [];
        foreach ($products as $product) {
            if (!$product->isStockable()) {
                continue;
            }
            $unit = $units[$product->unitId] ??= $this->units->findUnit($organizationId, $product->unitId);
            $choices[] = [
                'id' => $product->id,
                'sku' => $product->sku,
                'name' => $product->name,
                'unit_code' => $unit?->code ?? '—',
            ];
        }

        return $choices;
    }
}
