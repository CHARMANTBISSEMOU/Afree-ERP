<?php

declare(strict_types=1);

namespace Afree\Inventory\Http\Controllers;

use Afree\Inventory\Application\InitialStockProduct;
use Afree\Inventory\Application\StockLevelService;
use Afree\Inventory\Application\WarehouseService;
use Afree\Inventory\Domain\InventoryDomainException;
use Afree\Inventory\Http\Requests\StoreWarehouseRequest;
use Afree\Inventory\Http\Requests\UpdateWarehouseRequest;
use Afree\Inventory\Http\Resources\WarehouseResource;
use Afree\Inventory\Security\InventoryGate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\View\View;
use Illuminate\Validation\ValidationException;

final class WarehouseController
{
    public function __construct(
        private readonly WarehouseService $warehouses,
        private readonly StockLevelService $stockLevels,
        private readonly InventoryGate $gate,
        private readonly InitialStockProduct $initialProducts,
    ) {}

    public function index(Request $request): View|AnonymousResourceCollection
    {
        $this->requireAny($request, 'inventory.stock.read', 'inventory.warehouse.manage');

        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'in:active,inactive,all'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $perPage = (int) ($validated['per_page'] ?? config('inventory.per_page', 25));
        $paginator = $this->warehouses->paginate($this->org($request), $validated, $perPage);

        if ($this->isApi($request)) {
            return WarehouseResource::collection($paginator);
        }

        return view('inventory::warehouses.index', [
            'warehouses' => $paginator,
            'filters' => $validated,
            'can' => $this->canHelper($request),
            'multiWarehouseEnabled' => (bool) config('inventory.multi_warehouse_enabled', true),
        ]);
    }

    public function create(Request $request): View
    {
        $this->requireAny($request, 'inventory.warehouse.manage');
        $initial = $this->initialProducts->find(
            $request->query('initial_product'), $this->org($request), (int) $request->user()->id,
        );

        return view('inventory::warehouses.form', [
            'warehouse' => null,
            'can' => $this->canHelper($request),
            'initialProduct' => $initial,
        ]);
    }

    public function store(StoreWarehouseRequest $request): JsonResponse|RedirectResponse
    {
        $org = $this->org($request);
        $data = $request->validated();
        $initial = $this->isApi($request) ? null : $this->initialProducts->find(
            $request->input('initial_product'), $org, (int) $request->user()->id,
        );
        if ($initial && ($data['status'] ?? 'active') !== 'active') {
            throw ValidationException::withMessages(['status' => 'Un entrepôt actif est nécessaire pour enregistrer une entrée.']);
        }

        try {
            $summary = $this->warehouses->create($org, $data);
        } catch (InventoryDomainException $e) {
            return $this->domainErrorResponse($request, $e);
        }

        if ($this->isApi($request)) {
            return (new WarehouseResource($summary))
                ->response()
                ->setStatusCode(201);
        }

        if ($initial) {
            return redirect()->route('inventory.movements.receipt.create', ['initial_product' => $initial->id])
                ->with('inventory_notice', 'Entrepôt créé. Vous pouvez maintenant saisir la quantité.');
        }

        return redirect()
            ->route('inventory.warehouses.show', $summary->id)
            ->with('inventory_notice', __('inventory::inventory.warehouses.created'));
    }

    public function show(Request $request, string $warehouse): View|WarehouseResource
    {
        $this->requireAny($request, 'inventory.stock.read', 'inventory.warehouse.manage');

        $org = $this->org($request);
        $record = $this->warehouses->find($org, $warehouse);
        abort_if($record === null, 404);

        if ($this->isApi($request)) {
            return new WarehouseResource($record);
        }

        $levels = $this->stockLevels->listLevels($org, ['warehouse_id' => $warehouse, 'state' => 'all'], 25);

        return view('inventory::warehouses.show', [
            'warehouse' => $record,
            'levels' => $levels['paginator'],
            'can' => $this->canHelper($request),
        ]);
    }

    public function edit(Request $request, string $warehouse): View
    {
        $this->requireAny($request, 'inventory.warehouse.manage');

        $record = $this->warehouses->find($this->org($request), $warehouse);
        abort_if($record === null, 404);

        return view('inventory::warehouses.form', [
            'warehouse' => $record,
            'can' => $this->canHelper($request),
        ]);
    }

    public function update(UpdateWarehouseRequest $request, string $warehouse): WarehouseResource|JsonResponse|RedirectResponse
    {
        $org = $this->org($request);
        if ($this->warehouses->find($org, $warehouse) === null) {
            abort(404);
        }

        try {
            $summary = $this->warehouses->update($org, $warehouse, $request->validated());
        } catch (InventoryDomainException $e) {
            return $this->domainErrorResponse($request, $e);
        }

        if ($this->isApi($request)) {
            return new WarehouseResource($summary);
        }

        return redirect()
            ->route('inventory.warehouses.show', $summary->id)
            ->with('inventory_notice', __('inventory::inventory.warehouses.updated'));
    }

    public function setDefault(Request $request, string $warehouse): WarehouseResource|JsonResponse|RedirectResponse
    {
        $this->requireAny($request, 'inventory.warehouse.manage');

        $org = $this->org($request);
        if ($this->warehouses->find($org, $warehouse) === null) {
            abort(404);
        }

        try {
            $summary = $this->warehouses->setDefault($org, $warehouse);
        } catch (InventoryDomainException $e) {
            return $this->domainErrorResponse($request, $e);
        }

        if ($this->isApi($request)) {
            return new WarehouseResource($summary);
        }

        return redirect()
            ->route('inventory.warehouses.show', $summary->id)
            ->with('inventory_notice', __('inventory::inventory.warehouses.default_updated'));
    }

    private function org(Request $request): string
    {
        return (string) $request->attributes->get('organization_id');
    }

    private function isApi(Request $request): bool
    {
        return $request->routeIs('inventory.api.*');
    }

    private function requireAny(Request $request, string ...$permissions): void
    {
        abort_unless(
            $this->gate->allowsAny((int) $request->user()->id, $this->org($request), ...$permissions),
            403
        );
    }

    private function canHelper(Request $request): \Closure
    {
        $userId = (int) $request->user()->id;
        $orgId = $this->org($request);

        return fn (string $permission): bool => $this->gate->allows($userId, $orgId, $permission);
    }

    private function domainErrorResponse(Request $request, InventoryDomainException $e): JsonResponse|RedirectResponse
    {
        if ($this->isApi($request)) {
            $status = $e->errorCode === 'inventory.warehouse_not_found' ? 404 : 422;

            return response()->json([
                'code' => $e->errorCode,
                'message' => $e->getMessage(),
            ], $status);
        }

        return back()->withInput()->withErrors(['warehouse' => $e->getMessage()]);
    }
}
