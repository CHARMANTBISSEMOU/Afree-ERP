<?php

declare(strict_types=1);

namespace Afree\Purchase\Http\Controllers;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Purchase\Application\PurchaseOrderService;
use Afree\Purchase\Domain\MoneyCalculator;
use Afree\Purchase\Domain\PurchaseDomainException;
use Afree\Purchase\Http\Requests\OrderActionRequest;
use Afree\Purchase\Http\Requests\StorePurchaseOrderRequest;
use Afree\Purchase\Infrastructure\Models\PurchaseOrder;
use Afree\Purchase\Infrastructure\Models\PurchaseOrderApproval;
use Afree\Purchase\Infrastructure\Models\PurchaseOrderLine;
use Afree\Purchase\Infrastructure\Models\PurchaseOrderStatusHistory;
use Afree\Purchase\Security\PurchaseGate;
use Afree\Catalog\Contracts\Services\ProductQuery;
use Afree\Partners\Contracts\Services\PartnerSearch;
use Afree\Inventory\Contracts\Services\StockQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Contracts\Container\Container;
use Illuminate\View\View;

/**
 * Contrôleur mince pour les commandes fournisseurs : autorisation, validation et délégation uniquement.
 */
final class PurchaseOrderController
{
    use InteractsWithPurchaseRequests;

    public const FILTERS = [
        'status' => ['nullable', 'in:all,draft,submitted,pending_approval,open,partially_received,received,cancelled'],
        'supplier_id' => ['nullable', 'uuid'],
        'from' => ['nullable', 'date_format:Y-m-d'],
        'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
    ];

    public function __construct(
        private readonly PurchaseOrderService $orders,
        private readonly PurchaseGate $gate,
    ) {}

    protected function gate(): PurchaseGate
    {
        return $this->gate;
    }

    public function index(Request $request, PartnerSearch $partners): View|JsonResponse
    {
        $this->requirePermission($request, 'purchase.order.read');
        $request->validate(self::FILTERS);

        $status = $request->query('status');
        $page = $this->orders->list(
            $this->org($request),
            is_string($status) ? $status : null,
            (int) config('purchase.per_page', 25),
            is_string($request->query('supplier_id')) ? $request->query('supplier_id') : null,
            is_string($request->query('from')) ? $request->query('from') : null,
            is_string($request->query('to')) ? $request->query('to') : null
        );

        if ($this->isApi($request)) {
            return response()->json($page->through(fn (PurchaseOrder $order): array => $this->serializeOrder($order)));
        }

        $org = $this->org($request);
        return view('purchase::orders.index', [
            'orders' => $page,
            'suppliers' => $partners->search($org, '', 'supplier', 100),
            'canCreate' => $this->gate->allows((int) $request->user()->id, $org, 'purchase.order.create'),
            'canManageApprovals' => $this->gate->allows((int) $request->user()->id, $org, 'purchase.approval.manage'),
        ]);
    }

    public function create(Request $request, PartnerSearch $partners, ProductQuery $products): View
    {
        $this->requirePermission($request, 'purchase.order.create');
        $org = $this->org($request);
        $productsById = [];
        foreach ($products->searchActive($org, '', 100) as $product) {
            if ($product->isStockable()) {
                $productsById[$product->id] = $product;
            }
        }
        // Keep a selection even when the newly created article sorts outside the first 100.
        foreach (array_slice((array) $request->old('lines', []), 0, 50) as $line) {
            $id = is_array($line) ? ($line['product_id'] ?? null) : null;
            if (is_string($id) && Str::isUuid($id) && !isset($productsById[$id])) {
                $product = $products->findActive($org, $id);
                if ($product?->isStockable()) {
                    $productsById[$id] = $product;
                }
            }
        }

        $actor = (int) $request->user()->id;
        $active = app(ModuleLifecycle::class)->activeModuleIds($org);
        $canCreateProduct = Route::has(['catalog.api.products.store', 'catalog.api.resources.index'])
            && in_array('afree_catalog', $active, true)
            && $this->gate->allows($actor, $org, ModuleLifecycle::permission('afree_catalog'))
            && $this->gate->allows($actor, $org, 'catalog.product.read')
            && $this->gate->allows($actor, $org, 'catalog.product.create');

        $canCreateSupplier = Route::has(['partners.suppliers.create', 'partners.suppliers.store'])
            && in_array('afree_partners', $active, true)
            && $this->gate->allows($actor, $org, ModuleLifecycle::permission('afree_partners'))
            && $this->gate->allows($actor, $org, 'partners.supplier.create');
        $supplierChoices = collect($partners->search($org, '', 'supplier', 100))->keyBy('id');
        $previousSupplier = $request->old('supplier_id');
        if (is_string($previousSupplier) && Str::isUuid($previousSupplier) && ! $supplierChoices->has($previousSupplier)) {
            $supplier = app(\Afree\Partners\Contracts\Services\SupplierQuery::class)->findById($org, $previousSupplier);
            if ($supplier?->status === \Afree\Partners\Contracts\Dto\PartnerStatus::Active) {
                $supplierChoices->put($previousSupplier, $supplier);
            }
        }

        return view('purchase::orders.create', [
            'suppliers' => $supplierChoices->values()->all(),
            'products' => array_values($productsById),
            'canCreateProduct' => $canCreateProduct,
            'canCreateSupplier' => $canCreateSupplier,
            'catalogUnitSettings' => $canCreateProduct && Route::has('catalog.settings.index')
                && $this->gate->allows($actor, $org, 'catalog.unit.manage')
                ? route('catalog.settings.index', ['resource' => 'units']) : null,
        ]);
    }

    public function approvals(Request $request): View|JsonResponse
    {
        $this->requirePermission($request, 'purchase.order.approve');
        $orders = $this->orders->list($this->org($request), 'pending_approval', (int) config('purchase.per_page', 25));
        if ($this->isApi($request)) {
            return response()->json($orders->through(fn (PurchaseOrder $order): array => $this->serializeOrder($order)));
        }
        return view('purchase::orders.approvals', ['orders' => $orders]);
    }

    public function receipts(Request $request): View|JsonResponse
    {
        $this->requirePermission($request, 'purchase.receipt.create');
        $orders = $this->orders->listReceivable($this->org($request), (int) config('purchase.per_page', 25));
        if ($this->isApi($request)) {
            return response()->json($orders->through(fn (PurchaseOrder $order): array => $this->serializeOrder($order)));
        }
        return view('purchase::orders.receipts', ['orders' => $orders]);
    }

    public function store(StorePurchaseOrderRequest $request): JsonResponse|RedirectResponse
    {
        $this->requirePermission($request, 'purchase.order.create');
        $data = $request->validated();

        try {
            $order = $this->orders->create(
                $this->org($request),
                (string) $data['supplier_id'],
                (string) ($data['currency'] ?? config('purchase.currency', 'XAF')),
                $data['lines'],
                (int) $request->user()->id,
                $data['expected_delivery_date'] ?? null,
            );
        } catch (PurchaseDomainException $e) {
            return $this->domainError($request, $e);
        }

        if ($this->isApi($request)) {
            return response()->json(['data' => $this->serializeOrder($order, includeRelations: true)], 201);
        }

        return redirect()->route('purchase.orders.index');
    }

    public function show(Request $request, string $order, Container $container): JsonResponse|RedirectResponse|View
    {
        $this->requirePermission($request, 'purchase.order.read');

        try {
            $record = $this->orders->findForOrganization($this->org($request), $order);
        } catch (PurchaseDomainException $e) {
            return $this->domainError($request, $e);
        }

        if ($this->isApi($request)) {
            return response()->json(['data' => $this->serializeOrder($record, includeRelations: true)]);
        }
        $org = $this->org($request);
        $actor = (int) $request->user()->id;
        $activeModules = $container->make(ModuleLifecycle::class)->activeModuleIds($org);
        $stockAvailable = in_array('afree_inventory', $activeModules, true)
            && in_array('afree_catalog', $activeModules, true)
            && $container->bound(StockQuery::class);
        $canReceive = $this->gate->allows($actor, $org, 'purchase.receipt.create');
        $warehouses = $canReceive && $record->status->isReceivable() && $stockAvailable
            ? $container->make(StockQuery::class)->listWarehouses($org)
            : [];
        $canViewStockMovements = $stockAvailable
            && Route::has('inventory.movements.index')
            && $this->gate->allowsAny($actor, $org, ModuleLifecycle::permission('afree_inventory'), ModuleLifecycle::permission('afree_stock'))
            && $this->gate->allows($actor, $org, 'inventory.stock.read');
        $isAuthor = $record->created_by !== null && (int) $record->created_by === $actor;
        $alreadyApproved = $record->approvals->contains(static fn (PurchaseOrderApproval $approval): bool => (int) $approval->approver_id === $actor);

        return view('purchase::orders.show', [
            'order' => $record,
            'canViewStockMovements' => $canViewStockMovements,
            'stockAvailable' => $stockAvailable,
            'warehouses' => $warehouses,
            'canSubmit' => $this->gate->allows($actor, $org, 'purchase.order.submit'),
            'canApprove' => !$isAuthor && !$alreadyApproved && $this->gate->allows($actor, $org, 'purchase.order.approve'),
            'canCancel' => $this->gate->allows($actor, $org, 'purchase.order.cancel'),
            'canReceive' => $canReceive,
            'isAuthor' => $isAuthor,
            'alreadyApproved' => $alreadyApproved,
            'remainingApprovals' => max(0, (int) $record->required_approvals - $record->approvals->count()),
        ]);
    }

    public function submit(OrderActionRequest $request, string $order): JsonResponse|RedirectResponse
    {
        $this->requirePermission($request, 'purchase.order.submit');

        try {
            $record = $this->orders->submit(
                $this->org($request),
                $order,
                (int) $request->user()->id,
                $request->validated('reason'),
            );
        } catch (PurchaseDomainException $e) {
            return $this->domainError($request, $e);
        }

        return $this->actionResponse($request, $record);
    }

    public function approve(OrderActionRequest $request, string $order): JsonResponse|RedirectResponse
    {
        $this->requirePermission($request, 'purchase.order.approve');

        try {
            $record = $this->orders->approve(
                $this->org($request),
                $order,
                (int) $request->user()->id,
                $request->validated('reason'),
            );
        } catch (PurchaseDomainException $e) {
            return $this->domainError($request, $e);
        }

        return $this->actionResponse($request, $record);
    }

    public function cancel(OrderActionRequest $request, string $order): JsonResponse|RedirectResponse
    {
        $this->requirePermission($request, 'purchase.order.cancel');

        try {
            $record = $this->orders->cancel(
                $this->org($request),
                $order,
                (int) $request->user()->id,
                $request->validated('reason'),
            );
        } catch (PurchaseDomainException $e) {
            return $this->domainError($request, $e);
        }

        return $this->actionResponse($request, $record);
    }

    private function actionResponse(Request $request, PurchaseOrder $order): JsonResponse|RedirectResponse
    {
        if ($this->isApi($request)) {
            return response()->json(['data' => $this->serializeOrder($order, includeRelations: true)]);
        }

        if ($this->gate->allows((int) $request->user()->id, $this->org($request), 'purchase.order.read')) {
            return redirect()->route('purchase.orders.show', $order->id);
        }

        return redirect()->route('purchase.orders.index');
    }

    /** @return array<string, mixed> */
    private function serializeOrder(PurchaseOrder $order, bool $includeRelations = false): array
    {
        $payload = [
            'id' => $order->id,
            'reference' => $order->reference,
            'supplier_id' => $order->supplier_id,
            'supplier_name_snapshot' => $order->supplier_name_snapshot,
            'status' => $order->status->value,
            'currency' => $order->currency,
            'expected_delivery_date' => $order->expected_delivery_date?->toDateString(),
            'payment_term_id' => $order->payment_term_id,
            'payment_term_days' => $order->payment_term_days,
            'total_excl_tax' => MoneyCalculator::format((string) $order->total_excl_tax, 2),
            'total_tax' => MoneyCalculator::format((string) $order->total_tax, 2),
            'total_incl_tax' => MoneyCalculator::format((string) $order->total_incl_tax, 2),
            'approval_threshold_snapshot' => $order->approval_threshold_snapshot !== null
                ? MoneyCalculator::format((string) $order->approval_threshold_snapshot, 2)
                : null,
            'required_approvals' => (int) $order->required_approvals,
            'created_by' => $order->created_by,
            'approved_by' => $order->approved_by,
            'submitted_at' => $order->submitted_at?->toIso8601String(),
            'approved_at' => $order->approved_at?->toIso8601String(),
            'cancelled_at' => $order->cancelled_at?->toIso8601String(),
        ];

        if (! $includeRelations) {
            return $payload;
        }

        $payload['lines'] = $order->lines->map(static fn (PurchaseOrderLine $l): array => [
            'id' => $l->id,
            'line_number' => $l->line_number,
            'product_id' => $l->product_id,
            'product_sku_snapshot' => $l->product_sku_snapshot,
            'product_name_snapshot' => $l->product_name_snapshot,
            'unit_code' => $l->unit_code,
            'ordered_qty' => MoneyCalculator::format((string) $l->ordered_qty, 3),
            'received_qty' => MoneyCalculator::format((string) $l->received_qty, 3),
            'remaining_qty' => MoneyCalculator::format((string) $l->remaining_qty, 3),
            'negotiated_unit_price' => MoneyCalculator::format((string) $l->negotiated_unit_price, 2),
            'tax_rate' => MoneyCalculator::format((string) $l->tax_rate, 4),
            'line_total_excl_tax' => MoneyCalculator::format((string) $l->line_total_excl_tax, 2),
            'line_total_incl_tax' => MoneyCalculator::format((string) $l->line_total_incl_tax, 2),
        ])->all();

        $payload['approvals'] = $order->approvals->map(static fn (PurchaseOrderApproval $a): array => [
            'id' => $a->id,
            'approver_id' => $a->approver_id,
            'reason' => $a->reason,
            'approved_at' => $a->approved_at?->toIso8601String(),
        ])->all();

        $payload['status_history'] = $order->statusHistory->map(static fn (PurchaseOrderStatusHistory $h): array => [
            'from_status' => $h->from_status,
            'to_status' => $h->to_status,
            'actor_id' => $h->actor_id,
            'reason' => $h->reason,
        ])->all();

        return $payload;
    }
}
