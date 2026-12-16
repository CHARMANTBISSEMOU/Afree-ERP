<?php
declare(strict_types=1);

namespace Afree\Inventory\Http\Controllers;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Catalog\Contracts\Services\ProductQuery;
use Afree\Catalog\Contracts\Services\UnitQuery;
use Afree\Inventory\Security\InventoryGate;
use Afree\Inventory\Application\InitialStockProduct;
use Afree\Inventory\Application\MovementService;
use Afree\Inventory\Application\StockLevelService;
use Afree\Inventory\Application\WarehouseService;
use Afree\Inventory\Domain\InventoryException;
use Afree\Inventory\Domain\Quantity;
use Afree\Inventory\Infrastructure\Models\StockMovement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

final class MovementController
{
    /** Libellés affichés dans l'historique, par type de mouvement. */
    private const TYPE_LABELS = [
        'receipt' => 'Entrée',
        'issue' => 'Sortie',
        'transfer_out' => 'Transfert sortant',
        'transfer_in' => 'Transfert entrant',
        'adjustment_in' => 'Ajustement +',
        'adjustment_out' => 'Ajustement −',
    ];

    /** Types qui ajoutent du stock (les autres en retirent). */
    private const INCOMING_TYPES = ['receipt', 'transfer_in', 'adjustment_in'];

    public function __construct(
        private MovementService $service,
        private InventoryGate $gate,
        private StockLevelService $stockLevels,
        private WarehouseService $warehouses,
        private ProductQuery $products,
        private UnitQuery $units,
        private InitialStockProduct $initialProducts,
    ) {}

    // ---------- Écrans de saisie ----------

    /** Écran : formulaire « Enregistrer une entrée ». */
    public function createReceipt(Request $request): View
    {
        return $this->movementForm($request, 'inventory::movements.receipt');
    }

    /** Écran : formulaire « Enregistrer une sortie ». */
    public function createIssue(Request $request): View
    {
        return $this->movementForm($request, 'inventory::movements.issue');
    }

    /** Écran : formulaire « Transférer entre entrepôts ». */
    public function createTransfer(Request $request): View
    {
        return $this->movementForm($request, 'inventory::movements.transfer');
    }

    /** Écran : enregistre l'entrée puis affiche le stock (POST → redirection → GET). */
    public function storeReceipt(Request $request): RedirectResponse
    {
        $org = $this->authorize($request, 'inventory.movement.create');
        $data = $request->validate($this->formRules() + [
            'initial_product' => 'nullable|uuid|same:product_id',
        ]);
        $initial = $this->initialProducts->find($data['initial_product'] ?? null, $org, (int) $request->user()->id);

        try {
            $movement = $this->service->receive(
                $org, $data['product_id'], $data['warehouse_id'], trim($data['quantity']),
                $data['reason'], $this->sourceReference($data), 'web:'.$data['idempotency_key'], (int) $request->user()->id
            );
        } catch (InventoryException $e) {
            return back()->withInput()->withErrors(['quantity' => $e->getMessage()]);
        }

        $notice = $movement->wasRecentlyCreated
            ? 'Entrée enregistrée.'
            : 'Cette entrée était déjà enregistrée : rien n\'a été ajouté une deuxième fois.';

        if ($initial !== null && ! $this->gate->allows((int) $request->user()->id, $org, 'inventory.stock.read')) {
            return redirect()->route('inventory.movements.receipt.create')->with('inventory_notice', $notice);
        }

        return redirect()
            ->route('inventory.stock.index', ['warehouse_id' => $data['warehouse_id']]
                + ($initial ? ['product' => $initial->id] : []))
            ->with('inventory_notice', $notice);
    }

    /** Écran : enregistre la sortie (refusée si le disponible ne suffit pas). */
    public function storeIssue(Request $request): RedirectResponse
    {
        $org = $this->authorize($request, 'inventory.movement.create');
        $data = $request->validate($this->formRules());

        try {
            $movement = $this->service->issue(
                $org, $data['product_id'], $data['warehouse_id'], trim($data['quantity']),
                $data['reason'], $this->sourceReference($data), 'web:'.$data['idempotency_key'], (int) $request->user()->id
            );
        } catch (InventoryException $e) {
            return back()->withInput()->withErrors(['quantity' => $e->getMessage()]);
        }

        $notice = $movement->wasRecentlyCreated
            ? 'Sortie enregistrée.'
            : 'Cette sortie était déjà enregistrée : rien n\'a été retiré une deuxième fois.';

        return redirect()
            ->route('inventory.stock.index', ['warehouse_id' => $data['warehouse_id']])
            ->with('inventory_notice', $notice);
    }

    /** Écran : enregistre le transfert (sortie de A + entrée dans B, dans la même transaction). */
    public function storeTransfer(Request $request): RedirectResponse
    {
        $org = $this->authorize($request, 'inventory.movement.create');
        $data = $request->validate($this->formRules() + [
            'to_warehouse_id' => 'required|uuid|different:warehouse_id',
        ], [
            'to_warehouse_id.different' => 'Choisissez un entrepôt de destination différent de l\'entrepôt de départ.',
        ]);

        try {
            $this->service->transfer(
                $org, $data['product_id'], $data['warehouse_id'], $data['to_warehouse_id'], trim($data['quantity']),
                $data['reason'], $this->sourceReference($data), 'web:'.$data['idempotency_key'], (int) $request->user()->id
            );
        } catch (InventoryException $e) {
            $field = $e->errorCode === 'inventory.same_warehouse' ? 'to_warehouse_id' : 'quantity';

            return back()->withInput()->withErrors([$field => $e->getMessage()]);
        }

        return redirect()
            ->route('inventory.movements.index', ['product_id' => $data['product_id']])
            ->with('inventory_notice', 'Transfert enregistré : la sortie et l\'entrée apparaissent dans l\'historique.');
    }

    // ---------- Historique ----------

    /** Écran : historique des mouvements, avec filtres. */
    public function history(Request $request): View
    {
        $org = $this->authorize($request, 'inventory.stock.read');
        $filters = $request->validate($this->historyRules() + ['movement_id' => 'nullable|uuid']);

        $query = $this->historyQuery($org, $filters);
        if (!empty($filters['movement_id'])) {
            $query->whereKey($filters['movement_id']);
        }
        $movements = $query->paginate(25)->withQueryString();

        $warehouseNames = [];
        foreach ($this->warehouses->list($org, activeOnly: false) as $warehouse) {
            $warehouseNames[$warehouse->id] = $warehouse->code.' · '.$warehouse->name;
        }

        // Article de chaque ligne : lecture historique (un article archivé reste lisible).
        $productNames = [];
        foreach ($movements->getCollection()->pluck('product_id')->unique() as $productId) {
            $product = $this->products->findHistorical($org, $productId);
            $productNames[$productId] = $product === null ? 'Article introuvable' : $product->sku.' · '.$product->name;
        }

        $rows = $movements->getCollection()->map(function (StockMovement $m) use ($warehouseNames, $productNames): array {
            $incoming = in_array($m->type, self::INCOMING_TYPES, true);

            return [
                'date' => $m->created_at?->format('d/m/Y H:i'),
                'type' => $m->type,
                'type_label' => self::TYPE_LABELS[$m->type] ?? $m->type,
                'incoming' => $incoming,
                'product' => $productNames[$m->product_id] ?? '—',
                'warehouse' => $warehouseNames[$m->warehouse_id] ?? '—',
                'quantity' => ($incoming ? '+' : '−').Quantity::fromDatabase($m->quantity)->display(),
                'reason' => $m->reason,
                'source_reference' => $m->source_reference,
                'transfer_group_id' => $m->transfer_group_id,
            ];
        })->all();

        return view('inventory::movements.index', [
            'movements' => $movements,
            'rows' => $rows,
            'filters' => $filters,
            'typeLabels' => self::TYPE_LABELS,
            'products' => $this->stockLevels->activeStockableChoices($org),
            'warehouses' => $this->warehouses->list($org, activeOnly: false),
        ]);
    }

    // ---------- API ----------

    public function index(Request $request): JsonResponse
    {
        $org = $this->authorize($request, 'inventory.stock.read');
        $filters = $request->validate($this->historyRules());

        return response()->json($this->historyQuery($org, $filters)->paginate(50));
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

    // ---------- Outils internes ----------

    /** Données communes aux trois formulaires (entrée, sortie, transfert). */
    private function movementForm(Request $request, string $view): View
    {
        $org = $this->authorize($request, 'inventory.movement.create');
        $userId = (int) $request->user()->id;
        $initial = $view === 'inventory::movements.receipt'
            ? $this->initialProducts->find($request->query('initial_product'), $org, $userId) : null;
        if ($initial !== null) {
            $inventoryRead = $this->gate->allows($userId, $org, 'inventory.stock.read');
            $catalogRead = $this->gate->allows($userId, $org, ModuleLifecycle::permission('afree_catalog'))
                && $this->gate->allows($userId, $org, 'catalog.product.read');

            return view($view, [
                'products' => [],
                'warehouses' => $this->warehouses->list($org, activeOnly: true),
                'initialProduct' => $initial,
                'initialUnit' => $this->units->findUnit($org, $initial->unitId)?->name,
                'catalogProductUrl' => $catalogRead ? route('catalog.products.show', $initial->id) : null,
                'initialWarehouseUrl' => $this->gate->allows($userId, $org, 'inventory.warehouse.manage')
                    ? route('inventory.warehouses.create', ['initial_product' => $initial->id]) : null,
                'receiptBackUrl' => $inventoryRead ? route('inventory.stock.index', ['product' => $initial->id]) : route('inventory.movements.receipt.create'),
                'idempotencyKey' => old('idempotency_key', (string) Str::uuid()),
            ]);
        }
        $products = $this->stockLevels->activeStockableChoices($org);
        $lookup = $this->lookupProduct($org, trim((string) $request->query('code', '')));

        // Article trouvé par code mais hors des 100 premiers choix : on l'ajoute à la liste.
        if (($lookup['status'] ?? null) === 'found' && !in_array($lookup['product']['id'], array_column($products, 'id'), true)) {
            array_unshift($products, $lookup['product']);
        }

        return view($view, [
            'products' => $products,
            'warehouses' => $this->warehouses->list($org, activeOnly: true),
            'lookup' => $lookup,
            'catalogCreateUrl' => $view === 'inventory::movements.receipt'
                && $this->gate->allows($userId, $org, ModuleLifecycle::permission('afree_catalog'))
                && $this->gate->allows($userId, $org, 'catalog.product.read')
                && $this->gate->allows($userId, $org, 'catalog.product.create')
                ? route('catalog.products.create') : null,
            'selectedProductId' => old('product_id', ($lookup['status'] ?? null) === 'found' ? $lookup['product']['id'] : null),
            // Une clé par formulaire affiché : un renvoi du même formulaire ne crée pas un 2e mouvement.
            'idempotencyKey' => old('idempotency_key', (string) Str::uuid()),
        ]);
    }

    /**
     * Appel au Catalogue (contrat ProductQuery) : retrouve un article par SKU ou par code-barres exact.
     *
     * @return array{code: string, status: string, product?: array<string, string>}|null
     */
    private function lookupProduct(string $org, string $code): ?array
    {
        if ($code === '' || mb_strlen($code) > 80) {
            return null;
        }

        $product = $this->products->findActiveBySku($org, $code);
        if ($product === null) {
            foreach ($this->products->searchActive($org, $code, 20) as $candidate) {
                if ($candidate->barcode !== null && $candidate->barcode === $code) {
                    $product = $candidate;
                    break;
                }
            }
        }

        if ($product === null) {
            return ['code' => $code, 'status' => 'missing'];
        }
        if (!$product->isStockable()) {
            return ['code' => $code, 'status' => 'not_stockable', 'product' => ['id' => $product->id, 'sku' => $product->sku, 'name' => $product->name, 'unit_code' => '—']];
        }

        $choice = null;
        foreach ($this->stockLevels->activeStockableChoices($org) as $candidate) {
            if ($candidate['id'] === $product->id) {
                $choice = $candidate;
                break;
            }
        }

        return ['code' => $code, 'status' => 'found', 'product' => $choice ?? [
            'id' => $product->id, 'sku' => $product->sku, 'name' => $product->name, 'unit_code' => '—',
        ]];
    }

    /** @return array<string, string> */
    private function formRules(): array
    {
        return [
            'product_id' => 'required|uuid',
            'warehouse_id' => 'required|uuid',
            'quantity' => 'required|string|max:20',
            'reason' => 'required|string|max:255',
            'source_reference' => 'nullable|string|max:120',
            'idempotency_key' => 'required|uuid',
        ];
    }

    /** @return array<string, string> */
    private function historyRules(): array
    {
        return [
            'product_id' => 'nullable|uuid',
            'warehouse_id' => 'nullable|uuid',
            'type' => 'nullable|in:'.implode(',', array_keys(self::TYPE_LABELS)),
            'from' => 'nullable|date_format:Y-m-d',
            'to' => 'nullable|date_format:Y-m-d',
        ];
    }

    /** Requête filtrée partagée par l'écran et l'API (toujours limitée à l'organisation active). */
    private function historyQuery(string $org, array $filters): Builder
    {
        $query = StockMovement::query()
            ->where('organization_id', $org)
            ->orderByDesc('created_at')
            ->orderBy('transfer_group_id')
            ->orderByDesc('type'); // dans un transfert : sortant puis entrant

        foreach (['product_id', 'warehouse_id', 'type'] as $filter) {
            if (!empty($filters[$filter])) {
                $query->where($filter, $filters[$filter]);
            }
        }
        if (!empty($filters['from'])) {
            $query->where('created_at', '>=', $filters['from'].' 00:00:00');
        }
        if (!empty($filters['to'])) {
            $query->where('created_at', '<=', $filters['to'].' 23:59:59');
        }

        return $query;
    }

    private function sourceReference(array $data): ?string
    {
        $ref = trim((string) ($data['source_reference'] ?? ''));

        return $ref === '' ? null : $ref;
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
