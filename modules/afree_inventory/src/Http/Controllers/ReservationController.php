<?php

declare(strict_types=1);

namespace Afree\Inventory\Http\Controllers;

use Afree\Base\Tenancy\OrganizationContext;
use Afree\Catalog\Contracts\Services\ProductQuery;
use Afree\Inventory\Contracts\Services\StockReservationGateway;
use Afree\Inventory\Domain\InventoryDomainException;
use Afree\Inventory\Domain\InventoryException;
use Afree\Inventory\Security\InventoryGate;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

final class ReservationController
{
    public function __construct(
        private readonly StockReservationGateway $reservations,
        private readonly ProductQuery $products,
        private readonly OrganizationContext $organizations,
        private readonly InventoryGate $gate,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $organizationId = $this->authorize($request);
        $data = $this->validatedFilters($request);

        return response()->json($this->query($organizationId, $data)->paginate(50)->withQueryString());
    }

    public function store(Request $request): JsonResponse
    {
        $organizationId = $this->authorize($request);
        $data = $request->validate([
            'organization_id' => ['prohibited'],
            'product_id' => ['required', 'uuid'],
            'warehouse_id' => ['required', 'uuid'],
            'quantity' => ['required', 'string', 'max:32'],
            'source_reference' => ['required', 'string', 'max:120'],
        ]);
        try {
            $reservation = $this->reservations->reserve(
                $organizationId,
                $data['product_id'],
                $data['warehouse_id'],
                $data['quantity'],
                $data['source_reference'],
                $this->idempotencyKey($request->header('Idempotency-Key')),
                (int) $request->user()->id,
            );
        } catch (InventoryException $exception) {
            return $this->inventoryError($exception->errorCode, $exception->getMessage(), $exception->status);
        } catch (InventoryDomainException $exception) {
            return $this->inventoryError($exception->errorCode, $exception->getMessage(), 422);
        }

        return response()->json(['data' => $reservation->toArray()], 201);
    }

    public function release(Request $request, string $reservation): JsonResponse
    {
        $organizationId = $this->authorize($request);
        $request->validate(['organization_id' => ['prohibited']]);

        try {
            $result = $this->reservations->release(
                $organizationId,
                $reservation,
                $this->idempotencyKey($request->header('Idempotency-Key')),
            );
        } catch (InventoryException $exception) {
            return $this->inventoryError($exception->errorCode, $exception->getMessage(), $exception->status);
        } catch (InventoryDomainException $exception) {
            return $this->inventoryError($exception->errorCode, $exception->getMessage(), 422);
        }

        return response()->json(['data' => $result->toArray()]);
    }

    public function commit(Request $request, string $reservation): JsonResponse
    {
        $organizationId = $this->authorize($request);
        $request->validate(['organization_id' => ['prohibited']]);

        try {
            $result = $this->reservations->commit(
                $organizationId,
                $reservation,
                $this->idempotencyKey($request->header('Idempotency-Key')),
                (int) $request->user()->id,
            );
        } catch (InventoryException $exception) {
            return $this->inventoryError($exception->errorCode, $exception->getMessage(), $exception->status);
        } catch (InventoryDomainException $exception) {
            return $this->inventoryError($exception->errorCode, $exception->getMessage(), 422);
        }

        return response()->json(['data' => $result->toArray()]);
    }

    public function webIndex(Request $request): View
    {
        $organizationId = $this->authorize($request);
        $filters = $this->validatedFilters($request);
        $rows = $this->query($organizationId, $filters)->paginate(25)->withQueryString();
        $productLabels = [];
        foreach ($rows as $row) {
            $product = $this->products->findHistorical($organizationId, (string) $row->product_id);
            $productLabels[$row->product_id] = $product === null
                ? (string) $row->product_id
                : $product->sku.' — '.$product->name;
        }
        $productOptions = array_values(array_filter(
            $this->products->searchActive($organizationId, '', 100),
            static fn ($product): bool => $product->isStockable(),
        ));
        $productFilterOptions = [];
        foreach ($productOptions as $product) {
            $productFilterOptions[$product->id] = $product;
        }
        $historicalProductIds = DB::table('inventory_reservations')
            ->where('organization_id', $organizationId)
            ->distinct()
            ->orderBy('product_id')
            ->limit(100)
            ->pluck('product_id');
        foreach ($historicalProductIds as $productId) {
            $product = $this->products->findHistorical($organizationId, (string) $productId);
            if ($product !== null && $product->isStockable()) {
                $productFilterOptions[$product->id] = $product;
            }
        }
        uasort($productFilterOptions, static fn ($left, $right): int => strcmp($left->sku, $right->sku));
        $productFilterOptions = array_values($productFilterOptions);
        $warehouseOptions = DB::table('inventory_warehouses')
            ->where('organization_id', $organizationId)
            ->where('status', 'active')
            ->orderBy('selection_priority')
            ->orderBy('name')
            ->get(['id', 'code', 'name']);
        $warehouseFilters = DB::table('inventory_warehouses')
            ->where('organization_id', $organizationId)
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'status']);

        return view('inventory::reservations.index', compact(
            'rows',
            'filters',
            'productLabels',
            'productOptions',
            'productFilterOptions',
            'warehouseOptions',
            'warehouseFilters',
        ));
    }

    public function webStore(Request $request): RedirectResponse
    {
        $organizationId = $this->authorize($request);
        $data = $request->validate([
            'organization_id' => ['prohibited'],
            'product_id' => ['required', 'uuid'],
            'warehouse_id' => ['required', 'uuid'],
            'quantity' => ['required', 'string', 'max:32'],
            'source_reference' => ['required', 'string', 'max:120'],
            'idempotency_key' => ['required', 'string', 'max:120'],
        ]);

        try {
            $this->reservations->reserve(
                $organizationId,
                $data['product_id'],
                $data['warehouse_id'],
                $data['quantity'],
                $data['source_reference'],
                $data['idempotency_key'],
                (int) $request->user()->id,
            );
        } catch (InventoryException|InventoryDomainException $exception) {
            return back()->withInput()->withErrors($exception->getMessage());
        }

        return redirect()->route('inventory.reservations.index')->with('inventory_notice', 'Réservation enregistrée.');
    }

    public function webRelease(Request $request, string $reservation): RedirectResponse
    {
        return $this->webTransition($request, $reservation, 'release');
    }

    public function webCommit(Request $request, string $reservation): RedirectResponse
    {
        return $this->webTransition($request, $reservation, 'commit');
    }

    private function webTransition(Request $request, string $reservation, string $operation): RedirectResponse
    {
        $organizationId = $this->authorize($request);
        $data = $request->validate([
            'organization_id' => ['prohibited'],
            'idempotency_key' => ['required', 'string', 'max:120'],
        ]);

        try {
            if ($operation === 'release') {
                $this->reservations->release($organizationId, $reservation, $data['idempotency_key']);
            } else {
                $this->reservations->commit(
                    $organizationId,
                    $reservation,
                    $data['idempotency_key'],
                    (int) $request->user()->id,
                );
            }
        } catch (InventoryException|InventoryDomainException $exception) {
            return back()->withErrors($exception->getMessage());
        }

        $message = $operation === 'release' ? 'Réservation libérée.' : 'Expédition confirmée.';

        return redirect()->route('inventory.reservations.index')->with('inventory_notice', $message);
    }

    /** @return array<string, mixed> */
    private function validatedFilters(Request $request): array
    {
        $toRules = ['nullable', 'date'];
        if ($request->filled('from')) {
            $toRules[] = 'after_or_equal:from';
        }

        return $request->validate([
            'organization_id' => ['prohibited'],
            'product_id' => ['nullable', 'uuid'],
            'warehouse_id' => ['nullable', 'uuid'],
            'status' => ['nullable', 'in:reserved,released,committed'],
            'from' => ['nullable', 'date'],
            'to' => $toRules,
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
    }

    /** @param array<string, mixed> $filters */
    private function query(string $organizationId, array $filters): Builder
    {
        $query = DB::table('inventory_reservations as r')
            ->join('inventory_warehouses as w', function ($join): void {
                $join->on('w.id', '=', 'r.warehouse_id')
                    ->on('w.organization_id', '=', 'r.organization_id');
            })
            ->where('r.organization_id', $organizationId)
            ->select([
                'r.id', 'r.product_id', 'r.warehouse_id', 'r.source_reference', 'r.quantity',
                'r.status', 'r.created_at', 'r.updated_at', 'w.code as warehouse_code', 'w.name as warehouse_name',
            ]);

        foreach (['product_id' => 'r.product_id', 'warehouse_id' => 'r.warehouse_id', 'status' => 'r.status'] as $filter => $column) {
            if (isset($filters[$filter]) && $filters[$filter] !== '') {
                $query->where($column, $filters[$filter]);
            }
        }
        if (isset($filters['from'])) {
            $query->where('r.created_at', '>=', $filters['from'].' 00:00:00');
        }
        if (isset($filters['to'])) {
            $query->where('r.created_at', '<=', $filters['to'].' 23:59:59.999999');
        }

        return $query->orderByDesc('r.created_at')->orderByDesc('r.id');
    }

    private function authorize(Request $request): string
    {
        $organizationId = $request->attributes->get('organization_id');
        abort_unless(is_string($organizationId), 403);
        abort_unless($this->gate->allows((int) $request->user()->id, $organizationId, 'inventory.reservation.manage'), 403);

        return $organizationId;
    }

    private function idempotencyKey(mixed $key): string
    {
        if (!is_string($key) || trim($key) === '' || strlen(trim($key)) > 120) {
            throw new InventoryException('inventory.idempotency_key_required', 'L’en-tête Idempotency-Key est obligatoire.', 422);
        }

        return trim($key);
    }

    private function inventoryError(string $code, string $message, int $status): JsonResponse
    {
        return response()->json(['error' => ['code' => $code, 'message' => $message]], $status);
    }
}
