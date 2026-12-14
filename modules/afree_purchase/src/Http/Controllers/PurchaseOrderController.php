<?php

declare(strict_types=1);

namespace Afree\Purchase\Http\Controllers;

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
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Contrôleur mince pour les commandes fournisseurs : autorisation, validation et délégation uniquement.
 */
final class PurchaseOrderController
{
    use InteractsWithPurchaseRequests;

    public function __construct(
        private readonly PurchaseOrderService $orders,
        private readonly PurchaseGate $gate,
    ) {}

    protected function gate(): PurchaseGate
    {
        return $this->gate;
    }

    public function index(Request $request): View|JsonResponse
    {
        $this->requirePermission($request, 'purchase.order.read');

        $status = $request->query('status');
        $page = $this->orders->list(
            $this->org($request),
            is_string($status) ? $status : null,
            (int) config('purchase.per_page', 25)
        );

        if ($this->isApi($request)) {
            return response()->json($page->through(fn (PurchaseOrder $order): array => $this->serializeOrder($order)));
        }

        return view('purchase::orders.index', ['orders' => $page]);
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
            );
        } catch (PurchaseDomainException $e) {
            return $this->domainError($request, $e);
        }

        if ($this->isApi($request)) {
            return response()->json(['data' => $this->serializeOrder($order, includeRelations: true)], 201);
        }

        return redirect()->route('purchase.orders.index');
    }

    public function show(Request $request, string $order): JsonResponse|RedirectResponse
    {
        $this->requirePermission($request, 'purchase.order.read');

        try {
            $record = $this->orders->findForOrganization($this->org($request), $order);
        } catch (PurchaseDomainException $e) {
            return $this->domainError($request, $e);
        }

        return response()->json(['data' => $this->serializeOrder($record, includeRelations: true)]);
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
