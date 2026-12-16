<?php

declare(strict_types=1);

namespace Afree\Inventory\Http\Controllers;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Base\Tenancy\OrganizationContext;
use Afree\Inventory\Application\CatalogLinks;
use Afree\Inventory\Application\InventoryCsv;
use Afree\Inventory\Application\StockLevelService;
use Afree\Inventory\Application\WarehouseService;
use Afree\Inventory\Contracts\Services\StockQuery;
use Afree\Inventory\Domain\InventoryDomainException;
use Afree\Inventory\Http\Requests\UpdateAlertThresholdRequest;
use Afree\Inventory\Http\Resources\StockLevelResource;
use Afree\Inventory\Security\InventoryGate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class StockLevelController
{
    public function __construct(
        private readonly StockLevelService $stockLevels,
        private readonly WarehouseService $warehouses,
        private readonly StockQuery $stockQuery,
        private readonly InventoryGate $gate,
        private readonly CatalogLinks $catalog,
    ) {}

    public function index(Request $request): View|JsonResponse
    {
        $org = $this->org($request);
        $userId = (int) $request->user()->id;
        abort_unless($this->gate->allows($userId, $org, 'inventory.stock.read'), 403);

        $validated = $this->filters($request);

        $perPage = (int) ($validated['per_page'] ?? config('inventory.per_page', 25));
        $result = $this->stockLevels->listLevels($org, $validated, $perPage);
        $paginator = $result['paginator'];

        if ($this->isApi($request)) {
            $resource = StockLevelResource::collection($paginator)->response()->getData(true);
            if (!empty($validated['product'])) {
                $availability = $this->stockQuery->getAvailability(
                    $org,
                    (string) $validated['product'],
                    $validated['warehouse_id'] ?? null
                );
                $resource['summary'] = $availability ? [
                    'product_id' => $availability->productId,
                    'sku' => $availability->sku,
                    'product_name' => $availability->productName,
                    'unit_code' => $availability->unitCode,
                    'archived' => $availability->archived,
                    'total_physical' => $availability->totalPhysical,
                    'total_reserved' => $availability->totalReserved,
                    'total_available' => $availability->totalAvailable,
                    'total_expected' => $availability->totalExpected,
                    'low_stock' => $availability->lowStock,
                ] : null;
            }

            return response()->json($resource);
        }

        $canManageWarehouses = $this->gate->allows($userId, $org, 'inventory.warehouse.manage');

        $permissions = app(OrganizationContext::class)->permissionSet($userId, $org);
        $canReadCatalogue = isset($permissions[ModuleLifecycle::permission('afree_catalog')], $permissions['catalog.product.read']);

        return view('inventory::stock.index', [
            'levels' => $paginator,
            'warehouses' => $this->warehouses->list($org, activeOnly: false),
            'activeWarehouses' => $this->warehouses->list($org, activeOnly: true),
            'productChoices' => $canManageWarehouses ? $this->stockLevels->activeStockableChoices($org) : [],
            'filters' => $validated,
            'expectedAvailable' => $result['expectedAvailable'],
            'can' => fn (string $permission): bool => $this->gate->allows($userId, $org, $permission),
            'catalog' => $this->catalog,
            'canReadCatalogue' => $canReadCatalogue,
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $org = $this->org($request);
        abort_unless($this->gate->allows((int) $request->user()->id, $org, 'inventory.stock.read'), 403);

        $filters = $this->filters($request) + ['page' => 1];
        $levels = $this->stockLevels->listLevels($org, $filters, PHP_INT_MAX)['paginator'];

        return InventoryCsv::download('stocks.csv', [
            'sku', 'product_name', 'unit_code', 'warehouse_code', 'warehouse_name',
            'physical_quantity', 'reserved_quantity', 'available_quantity', 'expected_quantity', 'archived',
        ], InventoryCsv::stockRows($levels));
    }

    /** @return array<string, mixed> */
    private function filters(Request $request): array
    {
        return $request->validate([
            'q' => ['nullable', 'string', 'max:160'],
            'product' => ['nullable', 'uuid'],
            'warehouse_id' => ['nullable', 'uuid'],
            'low_stock' => ['nullable', 'boolean'],
            'state' => ['nullable', 'in:active,archived,all'],
            'sort' => ['nullable', 'in:product,warehouse,available_asc,available_desc,physical_desc'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
    }

    public function updateThreshold(UpdateAlertThresholdRequest $request): JsonResponse|RedirectResponse
    {
        $org = $this->org($request);
        $data = $request->validated();

        try {
            $level = $this->stockLevels->setAlertThreshold(
                organizationId: $org,
                productId: (string) $data['product_id'],
                warehouseId: (string) $data['warehouse_id'],
                threshold: $data['alert_threshold'] ?? null,
            );
        } catch (InventoryDomainException $e) {
            if ($this->isApi($request)) {
                return response()->json([
                    'code' => $e->errorCode,
                    'message' => $e->getMessage(),
                ], 422);
            }

            return back()->withInput()->withErrors(['alert_threshold' => $e->getMessage()]);
        } catch (InvalidArgumentException $e) {
            if ($this->isApi($request)) {
                return response()->json([
                    'code' => 'inventory.invalid_quantity',
                    'message' => $e->getMessage(),
                ], 422);
            }

            return back()->withInput()->withErrors(['alert_threshold' => $e->getMessage()]);
        }

        if ($this->isApi($request)) {
            return response()->json([
                'warehouse_id' => $level->warehouseId,
                'warehouse_code' => $level->warehouseCode,
                'warehouse_name' => $level->warehouseName,
                'product_id' => $level->productId,
                'physical_quantity' => $level->physicalQuantity,
                'reserved_quantity' => $level->reservedQuantity,
                'available_quantity' => $level->availableQuantity,
                'expected_quantity' => $level->expectedQuantity,
                'alert_threshold' => $level->alertThreshold,
                'low_stock' => $level->lowStock,
            ]);
        }

        return redirect()
            ->route('inventory.stock.index')
            ->with('inventory_notice', __('inventory::inventory.stock.threshold_updated'));
    }

    private function org(Request $request): string
    {
        return (string) $request->attributes->get('organization_id');
    }

    private function isApi(Request $request): bool
    {
        return $request->routeIs('inventory.api.*');
    }
}
