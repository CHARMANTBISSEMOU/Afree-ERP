<?php

declare(strict_types=1);

namespace Afree\Inventory\Http\Controllers;

use Afree\Catalog\Contracts\Services\ProductQuery;
use Afree\Inventory\Application\AdjustmentService;
use Afree\Inventory\Application\InventoryCsv;
use Afree\Inventory\Application\StockLevelService;
use Afree\Inventory\Application\WarehouseService;
use Afree\Inventory\Domain\AdjustmentStatus;
use Afree\Inventory\Domain\InventoryDomainException;
use Afree\Inventory\Infrastructure\Models\StockAdjustment;
use Afree\Inventory\Infrastructure\Models\StockAdjustmentLine;
use Afree\Inventory\Security\InventoryGate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class AdjustmentController
{
    public function __construct(
        private readonly AdjustmentService $adjustments,
        private readonly WarehouseService $warehouses,
        private readonly ProductQuery $products,
        private readonly InventoryGate $gate,
        private readonly StockLevelService $stockLevels,
    ) {}

    /** Liste des inventaires, filtrable par statut et entrepôt. */
    public function index(Request $request): View|JsonResponse
    {
        $this->requireAny($request, 'inventory.stock.read', 'inventory.adjustment.create', 'inventory.adjustment.validate');
        $org = $this->org($request);

        $filters = $request->validate([
            'status' => ['nullable', 'in:all,draft,validated,cancelled'],
            'warehouse_id' => ['nullable', 'uuid'],
        ]);

        $query = StockAdjustment::query()
            ->where('organization_id', $org)
            ->withCount('lines')
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        $status = $filters['status'] ?? 'all';
        if ($status !== 'all') {
            $query->where('status', $status);
        }
        if (!empty($filters['warehouse_id'])) {
            $query->where('warehouse_id', $filters['warehouse_id']);
        }

        $page = $query->paginate((int) config('inventory.per_page', 25))->withQueryString();

        if ($this->isApi($request)) {
            return response()->json($page->through(fn (StockAdjustment $a): array => $this->toArray($a)));
        }

        return view('inventory::adjustments.index', [
            'adjustments' => $page,
            'filters' => $filters,
            'warehouseNames' => $this->warehouseNames($org),
            'can' => $this->canHelper($request),
        ]);
    }

    /** Formulaire d'ouverture d'un inventaire. */
    public function create(Request $request): View
    {
        $this->requireAny($request, 'inventory.adjustment.create');

        return view('inventory::adjustments.create', [
            'warehouses' => $this->warehouses->list($this->org($request), activeOnly: true),
            'can' => $this->canHelper($request),
        ]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $this->requireAny($request, 'inventory.adjustment.create');

        $data = $request->validate([
            'warehouse_id' => ['required', 'uuid'],
            'reason' => ['required', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $adjustment = $this->adjustments->createDraft(
                $this->org($request),
                $data['warehouse_id'],
                $data['reason'],
                $data['notes'] ?? null,
                (int) $request->user()->id,
            );
        } catch (InventoryDomainException $e) {
            return $this->domainError($request, $e);
        }

        if ($this->isApi($request)) {
            return response()->json($this->toArray($adjustment), 201);
        }

        return redirect()
            ->route('inventory.adjustments.show', $adjustment->id)
            ->with('inventory_notice', __('inventory::inventory.adjustments.created', ['reference' => $adjustment->reference]));
    }

    /** Détail : en-tête, lignes comptées, écarts et formulaire de comptage. */
    public function show(Request $request, string $adjustment): View|JsonResponse
    {
        $this->requireAny($request, 'inventory.stock.read', 'inventory.adjustment.create', 'inventory.adjustment.validate');
        $org = $this->org($request);

        $record = StockAdjustment::query()
            ->where('organization_id', $org)
            ->where('id', $adjustment)
            ->with(['lines' => fn ($q) => $q->orderBy('created_at')->orderBy('id')])
            ->first();
        abort_if($record === null, 404);

        // SKU et nom viennent du Catalogue (lecture historique : un article archivé reste lisible).
        $productInfo = [];
        foreach ($record->lines as $line) {
            $product = $this->products->findHistorical($org, $line->product_id);
            $productInfo[$line->product_id] = $product === null
                ? ['sku' => '?', 'name' => 'Article introuvable']
                : ['sku' => $product->sku, 'name' => $product->name];
        }

        if ($this->isApi($request)) {
            return response()->json($this->toArray($record) + [
                'lines' => $record->lines->map(fn (StockAdjustmentLine $l): array => [
                    'id' => $l->id,
                    'product_id' => $l->product_id,
                    'sku' => $productInfo[$l->product_id]['sku'],
                    'expected_qty' => $l->expected_qty,
                    'counted_qty' => $l->counted_qty,
                    'difference_qty' => $l->difference_qty,
                    'movement_id' => $l->movement_id,
                    'reason' => $l->reason,
                ])->all(),
            ]);
        }

        return view('inventory::adjustments.show', [
            'adjustment' => $record,
            'productInfo' => $productInfo,
            'warehouseName' => $this->warehouseNames($org)[$record->warehouse_id] ?? '—',
            'can' => $this->canHelper($request),
            // Liste des articles stockables actifs : on choisit le produit (son id), on ne tape plus de SKU.
            'products' => $record->status === AdjustmentStatus::Draft ? $this->stockLevels->activeStockableChoices($org) : [],
        ]);
    }

    /**
     * Saisie d'un comptage. À l'écran, l'article est choisi dans une liste (product_id).
     * L'API accepte aussi la référence produit (sku) pour rester compatible : elle est convertie
     * en product_id avant l'enregistrement, donc recompter par SKU ou par id corrige la même ligne.
     */
    public function storeLine(Request $request, string $adjustment): JsonResponse|RedirectResponse
    {
        $this->requireAny($request, 'inventory.adjustment.create');
        $org = $this->org($request);

        $data = $request->validate([
            'product_id' => ['required_without:sku', 'nullable', 'uuid'],
            'sku' => ['required_without:product_id', 'nullable', 'string', 'max:80'],
            'counted_qty' => ['required', 'string', 'max:20'],
            'reason' => ['nullable', 'string', 'max:255'],
        ], [
            'product_id.required_without' => 'Choisissez l\'article compté.',
        ]);

        $productId = $data['product_id'] ?? null;
        if (($data['sku'] ?? null) !== null) {
            $product = $this->products->findActiveBySku($org, (string) $data['sku']);
            if ($product === null) {
                return $this->domainError($request, new InventoryDomainException(
                    'inventory.product_not_found',
                    'Aucun article actif ne porte cette référence dans le catalogue.'
                ));
            }
            if ($productId !== null && $productId !== $product->id) {
                return $this->domainError($request, new InventoryDomainException(
                    'inventory.product_mismatch',
                    'La référence produit et l\'identifiant envoyés ne désignent pas le même article.'
                ));
            }
            $productId = $product->id;
        }

        try {
            $line = $this->adjustments->recordCount(
                $org,
                $adjustment,
                $productId,
                str_replace(',', '.', trim($data['counted_qty'])),
                $data['reason'] ?? null,
                (int) $request->user()->id,
            );
        } catch (InventoryDomainException $e) {
            return $this->domainError($request, $e);
        }

        if ($this->isApi($request)) {
            return response()->json([
                'id' => $line->id,
                'product_id' => $line->product_id,
                'expected_qty' => $line->expected_qty,
                'counted_qty' => $line->counted_qty,
                'difference_qty' => $line->difference_qty,
                'reason' => $line->reason,
            ], 201);
        }

        return redirect()
            ->route('inventory.adjustments.show', $adjustment)
            ->with('inventory_notice', __('inventory::inventory.adjustments.line_saved'));
    }

    public function countTemplate(Request $request): StreamedResponse
    {
        $this->requireAny($request, 'inventory.adjustment.create');

        return InventoryCsv::download('modele-comptages.csv', InventoryCsv::HEADERS, []);
    }

    public function importCounts(Request $request, string $adjustment, InventoryCsv $csv): RedirectResponse
    {
        $this->requireAny($request, 'inventory.adjustment.create');
        $org = $this->org($request);
        $record = StockAdjustment::query()->where('organization_id', $org)->findOrFail($adjustment);
        abort_unless($record->status === AdjustmentStatus::Draft, 409, 'Seul un brouillon peut être modifié.');

        $data = $request->validate(['csv' => ['required', 'file', 'extensions:csv', 'max:1024']]);
        $destination = redirect()->route('inventory.adjustments.show', $adjustment);
        try {
            $count = $csv->importCounts($data['csv']->getPathname(), $org, $adjustment, (int) $request->user()->id);
        } catch (InvalidArgumentException $e) {
            return $destination->withErrors(['csv' => $e->getMessage()]);
        }

        return $destination->with('inventory_notice', "{$count} comptage(s) importé(s). Le stock ne change qu’après validation.");
    }

    public function validateAdjustment(Request $request, string $adjustment): JsonResponse|RedirectResponse
    {
        $this->requireAny($request, 'inventory.adjustment.validate');

        try {
            $record = $this->adjustments->validate($this->org($request), $adjustment, (int) $request->user()->id);
        } catch (InventoryDomainException $e) {
            if (!$this->isApi($request) && $e->errorCode === 'inventory.adjustment_not_found') {
                abort(404);
            }

            return $this->domainError($request, $e);
        }

        if ($this->isApi($request)) {
            return response()->json($this->toArray($record));
        }

        return redirect()
            ->route('inventory.adjustments.show', $record->id)
            ->with('inventory_notice', 'Inventaire validé. Les écarts ont été enregistrés dans les mouvements de stock.');
    }

    public function cancel(Request $request, string $adjustment): JsonResponse|RedirectResponse
    {
        $this->requireAny($request, 'inventory.adjustment.create', 'inventory.adjustment.validate');

        try {
            $record = $this->adjustments->cancel($this->org($request), $adjustment, (int) $request->user()->id);
        } catch (InventoryDomainException $e) {
            return $this->domainError($request, $e);
        }

        if ($this->isApi($request)) {
            return response()->json($this->toArray($record));
        }

        return redirect()
            ->route('inventory.adjustments.show', $record->id)
            ->with('inventory_notice', __('inventory::inventory.adjustments.cancelled'));
    }

    // ---------- Outils ----------

    /** @return array<string, mixed> */
    private function toArray(StockAdjustment $a): array
    {
        return [
            'id' => $a->id,
            'reference' => $a->reference,
            'warehouse_id' => $a->warehouse_id,
            'status' => $a->status->value,
            'reason' => $a->reason,
            'notes' => $a->notes,
            'lines_count' => $a->lines_count ?? null,
            'validated_by' => $a->validated_by,
            'validated_at' => $a->validated_at?->toIso8601String(),
            'created_at' => $a->created_at?->toIso8601String(),
        ];
    }

    /** @return array<string, string> */
    private function warehouseNames(string $org): array
    {
        $names = [];
        foreach ($this->warehouses->list($org, activeOnly: false) as $w) {
            $names[$w->id] = $w->code.' · '.$w->name;
        }

        return $names;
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

    private function domainError(Request $request, InventoryDomainException $e): JsonResponse|RedirectResponse
    {
        if ($this->isApi($request)) {
            $status = in_array($e->errorCode, ['inventory.adjustment_not_found', 'inventory.warehouse_not_found'], true) ? 404 : 422;

            return response()->json(['code' => $e->errorCode, 'message' => $e->getMessage()], $status);
        }

        return back()->withInput()->withErrors(['adjustment' => $e->getMessage()]);
    }
}
