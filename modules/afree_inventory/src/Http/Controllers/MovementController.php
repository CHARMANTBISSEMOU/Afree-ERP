<?php
declare(strict_types=1);

namespace Afree\Inventory\Http\Controllers;

use Afree\Inventory\Security\InventoryGate;
use Afree\Inventory\Application\MovementService;
use Afree\Inventory\Application\StockLevelService;
use Afree\Inventory\Application\WarehouseService;
use Afree\Inventory\Domain\InventoryException;
use Afree\Inventory\Infrastructure\Models\StockMovement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

final class MovementController
{
    public function __construct(
        private MovementService $service,
        private InventoryGate $gate,
        private StockLevelService $stockLevels,
        private WarehouseService $warehouses,
    ) {}

    /** Écran : formulaire « Enregistrer une entrée ». */
    public function createReceipt(Request $request): View
    {
        $org = $this->authorize($request, 'inventory.movement.create');

        return view('inventory::movements.receipt', [
            'products' => $this->stockLevels->activeStockableChoices($org),
            'warehouses' => $this->warehouses->list($org, activeOnly: true),
            // Une clé par formulaire affiché : un renvoi du même formulaire ne crée pas une 2e entrée.
            'idempotencyKey' => old('idempotency_key', (string) Str::uuid()),
        ]);
    }

    /** Écran : enregistre l'entrée puis affiche le stock (POST → redirection → GET). */
    public function storeReceipt(Request $request): RedirectResponse
    {
        $org = $this->authorize($request, 'inventory.movement.create');

        $data = $request->validate([
            'product_id' => 'required|uuid',
            'warehouse_id' => 'required|uuid',
            'quantity' => 'required|string|max:20',
            'reason' => 'required|string|max:255',
            'idempotency_key' => 'required|uuid',
        ]);

        try {
            $movement = $this->service->receive(
                $org, $data['product_id'], $data['warehouse_id'], trim($data['quantity']),
                $data['reason'], null, 'web:'.$data['idempotency_key'], (int) $request->user()->id
            );
        } catch (InventoryException $e) {
            return back()->withInput()->withErrors(['quantity' => $e->getMessage()]);
        }

        $notice = $movement->wasRecentlyCreated
            ? 'Entrée enregistrée.'
            : 'Cette entrée était déjà enregistrée : rien n\'a été ajouté une deuxième fois.';

        return redirect()
            ->route('inventory.stock.index', ['warehouse_id' => $data['warehouse_id']])
            ->with('inventory_notice', $notice);
    }

    public function index(Request $request): JsonResponse
    {
        $org = $this->authorize($request, 'inventory.stock.read');

        $request->validate([
            'product_id' => 'nullable|uuid',
            'warehouse_id' => 'nullable|uuid',
            'type' => 'nullable|in:receipt,issue,transfer_out,transfer_in,adjustment_in,adjustment_out',
            'from' => 'nullable|date_format:Y-m-d',
            'to' => 'nullable|date_format:Y-m-d',
        ]);

        $query = StockMovement::query()->where('organization_id', $org)->latest();
        foreach (['product_id', 'warehouse_id', 'type'] as $filter) {
            if ($request->filled($filter)) {
                $query->where($filter, $request->input($filter));
            }
        }
        if ($request->filled('from')) {
            $query->where('created_at', '>=', $request->date('from'));
        }
        if ($request->filled('to')) {
            $query->where('created_at', '<=', $request->date('to')->endOfDay());
        }

        return response()->json($query->paginate(50));
    }

    public function store(Request $request): JsonResponse
    {
        $org = $this->authorize($request, 'inventory.movement.create');

        $data = $request->validate([
            'type' => 'required|in:receipt,issue,transfer',
            'product_id' => 'required|uuid',
            'warehouse_id' => 'required|uuid',
            'to_warehouse_id' => 'required_if:type,transfer|nullable|uuid',
            'quantity' => 'required|numeric',
            'reason' => 'required|string|max:255',
            'source_reference' => 'nullable|string|max:120',
        ]);

        $key = (string) $request->header('Idempotency-Key', '');
        if ($key === '' || strlen($key) > 100) {
            return $this->error('inventory.idempotency_key_required', "L'en-tête Idempotency-Key est obligatoire.", 422);
        }

        $quantity = (string) $data['quantity'];
        $userId = (int) $request->user()->id;
        $ref = $data['source_reference'] ?? null;

        try {
            $result = match ($data['type']) {
                'receipt' => $this->service->receive($org, $data['product_id'], $data['warehouse_id'], $quantity, $data['reason'], $ref, $key, $userId),
                'issue' => $this->service->issue($org, $data['product_id'], $data['warehouse_id'], $quantity, $data['reason'], $ref, $key, $userId),
                'transfer' => $this->service->transfer($org, $data['product_id'], $data['warehouse_id'], $data['to_warehouse_id'], $quantity, $data['reason'], $ref, $key, $userId),
            };
        } catch (InventoryException $e) {
            return $this->error($e->errorCode, $e->getMessage(), $e->status);
        }

        return response()->json(['data' => $result], 201);
    }

    private function authorize(Request $request, string $permission): string
    {
        $org = $request->attributes->get('organization_id');
        abort_unless(is_string($org), 403);
        abort_unless($this->gate->allows((int) $request->user()->id, $org, $permission), 403);
        return $org;
    }

    private function error(string $code, string $message, int $status): JsonResponse
    {
        return response()->json(['error' => ['code' => $code, 'message' => $message]], $status);
    }
}