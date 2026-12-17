<?php

declare(strict_types=1);

namespace Afree\Purchase\Application;

use Afree\Catalog\Contracts\Services\ProductQuery;
use Afree\Catalog\Contracts\Services\UnitQuery;
use Afree\Partners\Contracts\Exceptions\PartnerArchived;
use Afree\Partners\Contracts\Exceptions\PartnerNotFound;
use Afree\Partners\Contracts\Services\SupplierQuery;
use Afree\Purchase\Domain\ApprovalRuleEvaluator;
use Afree\Purchase\Domain\MoneyCalculator;
use Afree\Purchase\Domain\PurchaseDomainException;
use Afree\Purchase\Domain\PurchaseOrderStateMachine;
use Afree\Purchase\Domain\PurchaseOrderStatus;
use Afree\Purchase\Contracts\Events\PurchaseOrderCreated;
use Afree\Purchase\Contracts\Events\PurchaseOrderApproved;
use Afree\Purchase\Contracts\Events\PurchaseOrderCancelled;
use Afree\Purchase\Infrastructure\Models\ApprovalRule;
use Afree\Purchase\Infrastructure\Models\PurchaseOrder;
use Afree\Purchase\Infrastructure\Models\PurchaseOrderApproval;
use Afree\Purchase\Infrastructure\Models\PurchaseOrderLine;
use Afree\Purchase\Infrastructure\Models\PurchaseOrderStatusHistory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Orchestration des commandes fournisseurs et de leur circuit d'approbation.
 */
final class PurchaseOrderService
{
    public function __construct(
        private readonly SupplierQuery $suppliers,
        private readonly ProductQuery $products,
        private readonly UnitQuery $units,
    ) {}

    public function list(string $organizationId, ?string $status = null, int $perPage = 25, ?string $supplierId = null, ?string $from = null, ?string $to = null): LengthAwarePaginator
    {
        return $this->query($organizationId, $status, $supplierId, $from, $to)
            ->paginate($perPage)->withQueryString();
    }

    public function query(string $organizationId, ?string $status = null, ?string $supplierId = null, ?string $from = null, ?string $to = null): Builder
    {
        $query = PurchaseOrder::query()
            ->where('organization_id', $organizationId)
            ->withCount('lines')
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if ($status !== null && $status !== 'all') {
            $query->where('status', $status);
        }
        if ($supplierId !== null && $supplierId !== '') {
            $query->where('supplier_id', $supplierId);
        }
        if ($from !== null && $from !== '') {
            $query->whereDate('created_at', '>=', $from);
        }
        if ($to !== null && $to !== '') {
            $query->whereDate('created_at', '<=', $to);
        }

        return $query;
    }

    public function listReceivable(string $organizationId, int $perPage = 25): LengthAwarePaginator
    {
        return PurchaseOrder::query()
            ->where('organization_id', $organizationId)
            ->whereIn('status', [PurchaseOrderStatus::Open->value, PurchaseOrderStatus::PartiallyReceived->value])
            ->withCount('lines')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function findForOrganization(string $organizationId, string $orderId): PurchaseOrder
    {
        $order = PurchaseOrder::query()
            ->where('organization_id', $organizationId)
            ->where('id', $orderId)
            ->with(['lines', 'approvals', 'statusHistory', 'receipts.lines'])
            ->first();

        if ($order === null) {
            throw new PurchaseDomainException(
                'purchase.order_not_found',
                'Commande fournisseur introuvable pour l’organisation active.',
                404
            );
        }

        return $order;
    }

    /**
     * @param  list<array{product_id: string, ordered_qty: string, negotiated_unit_price: string, tax_rate?: string}>  $lines
     */
    public function create(
        string $organizationId,
        string $supplierId,
        string $currency,
        array $lines,
        int $actorId,
        ?string $expectedDeliveryDate = null,
        ?string $csvImportKey = null,
    ): PurchaseOrder {
        if ($lines === []) {
            throw new PurchaseDomainException(
                'purchase.empty_order_lines',
                'Une commande fournisseur doit contenir au moins une ligne.',
                422
            );
        }

        $normalizedCurrency = strtoupper(trim($currency));

        try {
            $supplier = $this->suppliers->requireActive($organizationId, $supplierId);
        } catch (PartnerNotFound $e) {
            throw new PurchaseDomainException('purchase.supplier_not_found', $e->getMessage(), 404);
        } catch (PartnerArchived $e) {
            throw new PurchaseDomainException('purchase.supplier_archived', $e->getMessage(), 422);
        }

        $preparedLines = [];
        $totalExclTax = '0.00';
        $totalTax = '0.00';
        $totalInclTax = '0.00';

        foreach ($lines as $index => $line) {
            $product = $this->products->findActive($organizationId, $line['product_id']);
            if ($product === null) {
                throw new PurchaseDomainException(
                    'purchase.product_not_found',
                    'Article introuvable ou archivé dans l’organisation active.',
                    422
                );
            }
            if (! $product->isStockable()) {
                throw new PurchaseDomainException(
                    'purchase.product_not_stockable',
                    'Seuls les articles stockables ou consommables peuvent être commandés dans ce parcours de réception.',
                    422
                );
            }

            $unit = $this->units->findUnit($organizationId, $product->unitId);
            $unitCode = $unit?->code ?? 'UN';

            try {
                $qty = MoneyCalculator::format($line['ordered_qty'], 3);
                $price = MoneyCalculator::format($line['negotiated_unit_price'], 2);
                $taxRate = MoneyCalculator::format($line['tax_rate'] ?? '0', 4);
                $totals = MoneyCalculator::lineTotals($qty, $price, $taxRate);
            } catch (InvalidArgumentException $e) {
                throw new PurchaseDomainException('purchase.invalid_line_amount', $e->getMessage(), 422);
            }

            $totalExclTax = bcadd($totalExclTax, $totals['excl_tax'], 2);
            $totalTax = bcadd($totalTax, $totals['tax'], 2);
            $totalInclTax = bcadd($totalInclTax, $totals['incl_tax'], 2);

            $preparedLines[] = [
                'line_number' => $index + 1,
                'product_id' => $product->id,
                'product_sku_snapshot' => $product->sku,
                'product_name_snapshot' => $product->name,
                'unit_code' => $unitCode,
                'ordered_qty' => $qty,
                'received_qty' => '0.000',
                'remaining_qty' => $qty,
                'negotiated_unit_price' => $price,
                'tax_rate' => $taxRate,
                'line_total_excl_tax' => $totals['excl_tax'],
                'line_total_incl_tax' => $totals['incl_tax'],
            ];
        }

        return DB::transaction(function () use (
            $organizationId,
            $supplier,
            $normalizedCurrency,
            $expectedDeliveryDate,
            $totalExclTax,
            $totalTax,
            $totalInclTax,
            $preparedLines,
            $actorId,
            $csvImportKey
        ): PurchaseOrder {
            $order = PurchaseOrder::create([
                'organization_id' => $organizationId,
                'reference' => $this->nextReference($organizationId),
                'supplier_id' => $supplier->id,
                'supplier_name_snapshot' => $supplier->name,
                'status' => PurchaseOrderStatus::Draft,
                'currency' => $normalizedCurrency,
                'expected_delivery_date' => $expectedDeliveryDate,
                'payment_term_id' => $supplier->paymentTermId,
                'payment_term_days' => $supplier->paymentTermDays,
                'total_excl_tax' => $totalExclTax,
                'total_tax' => $totalTax,
                'total_incl_tax' => $totalInclTax,
                'required_approvals' => 0,
                'created_by' => $actorId,
                'updated_by' => $actorId,
            ] + ($csvImportKey === null ? [] : ['csv_import_key' => $csvImportKey]));

            foreach ($preparedLines as $lineData) {
                PurchaseOrderLine::create($lineData + [
                    'organization_id' => $organizationId,
                    'purchase_order_id' => $order->id,
                ]);
            }

            $this->recordHistory($organizationId, $order->id, null, PurchaseOrderStatus::Draft, $actorId, 'Création du brouillon');
            event(new PurchaseOrderCreated($organizationId, $order->id, $order->reference, $actorId));

            return $order->load(['lines', 'statusHistory']);
        });
    }

    public function submit(string $organizationId, string $orderId, int $actorId, ?string $reason = null): PurchaseOrder
    {
        return DB::transaction(function () use ($organizationId, $orderId, $actorId, $reason): PurchaseOrder {
            $order = $this->lockOrder($organizationId, $orderId);

            PurchaseOrderStateMachine::transition($order->status, PurchaseOrderStatus::Submitted);

            if (! $order->lines()->exists()) {
                throw new PurchaseDomainException(
                    'purchase.empty_order_lines',
                    'Impossible de soumettre une commande sans ligne.',
                    422
                );
            }

            $rules = ApprovalRule::query()
                ->where('organization_id', $organizationId)
                ->get()
                ->map(static fn (ApprovalRule $r): array => [
                    'min_amount' => (string) $r->min_amount,
                    'max_amount' => $r->max_amount !== null ? (string) $r->max_amount : null,
                    'currency' => (string) $r->currency,
                    'required_approvals' => (int) $r->required_approvals,
                    'is_active' => (bool) $r->is_active,
                ])
                ->all();

            $eval = ApprovalRuleEvaluator::evaluate(
                (string) $order->total_incl_tax,
                (string) $order->currency,
                $rules
            );

            $this->recordHistory(
                $organizationId,
                $order->id,
                $order->status,
                PurchaseOrderStatus::Submitted,
                $actorId,
                $reason ?? 'Soumission de la commande'
            );

            $targetStatus = $eval['required_approvals'] > 0
                ? PurchaseOrderStatus::PendingApproval
                : PurchaseOrderStatus::Open;

            PurchaseOrderStateMachine::transition(PurchaseOrderStatus::Submitted, $targetStatus);

            $order->update([
                'status' => $targetStatus,
                'approval_threshold_snapshot' => $eval['threshold_snapshot'],
                'required_approvals' => $eval['required_approvals'],
                'submitted_at' => now(),
                'updated_by' => $actorId,
            ]);

            $this->recordHistory(
                $organizationId,
                $order->id,
                PurchaseOrderStatus::Submitted,
                $targetStatus,
                $actorId,
                $targetStatus === PurchaseOrderStatus::PendingApproval
                    ? 'Approbation requise selon règle de seuil'
                    : 'Ouverture automatique sous le seuil d’approbation'
            );

            return $order->refresh()->load(['lines', 'approvals', 'statusHistory']);
        });
    }

    public function approve(string $organizationId, string $orderId, int $actorId, ?string $reason = null): PurchaseOrder
    {
        return DB::transaction(function () use ($organizationId, $orderId, $actorId, $reason): PurchaseOrder {
            $order = $this->lockOrder($organizationId, $orderId);

            $existingApprovers = PurchaseOrderApproval::query()
                ->where('organization_id', $organizationId)
                ->where('purchase_order_id', $order->id)
                ->pluck('approver_id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all();

            ApprovalRuleEvaluator::assertCanApprove(
                $order->status,
                $order->created_by !== null ? (int) $order->created_by : null,
                $actorId,
                $existingApprovers
            );

            $now = now();
            PurchaseOrderApproval::create([
                'organization_id' => $organizationId,
                'purchase_order_id' => $order->id,
                'approver_id' => $actorId,
                'reason' => $reason !== null && trim($reason) !== '' ? trim($reason) : null,
                'approved_at' => $now,
            ]);

            $required = max(1, (int) $order->required_approvals);
            $approvalCount = count($existingApprovers) + 1;

            if ($approvalCount >= $required) {
                PurchaseOrderStateMachine::transition($order->status, PurchaseOrderStatus::Open);

                $order->update([
                    'status' => PurchaseOrderStatus::Open,
                    'approved_by' => $actorId,
                    'approved_at' => $now,
                    'updated_by' => $actorId,
                ]);

                $this->recordHistory(
                    $organizationId,
                    $order->id,
                    PurchaseOrderStatus::PendingApproval,
                    PurchaseOrderStatus::Open,
                    $actorId,
                    $reason ?? 'Commande approuvée'
                );
                event(new PurchaseOrderApproved($organizationId, $order->id, $order->reference, $actorId));
            } else {
                $order->update([
                    'updated_by' => $actorId,
                ]);
            }

            return $order->refresh()->load(['lines', 'approvals', 'statusHistory']);
        });
    }

    public function cancel(string $organizationId, string $orderId, int $actorId, ?string $reason = null): PurchaseOrder
    {
        return DB::transaction(function () use ($organizationId, $orderId, $actorId, $reason): PurchaseOrder {
            $order = $this->lockOrder($organizationId, $orderId);
            $from = $order->status;

            PurchaseOrderStateMachine::transition($from, PurchaseOrderStatus::Cancelled);

            $order->update([
                'status' => PurchaseOrderStatus::Cancelled,
                'cancelled_at' => now(),
                'updated_by' => $actorId,
            ]);

            $this->recordHistory(
                $organizationId,
                $order->id,
                $from,
                PurchaseOrderStatus::Cancelled,
                $actorId,
                $reason ?? 'Commande annulée'
            );
            event(new PurchaseOrderCancelled($organizationId, $order->id, $order->reference, $actorId));

            return $order->refresh()->load(['lines', 'approvals', 'statusHistory']);
        });
    }

    private function lockOrder(string $organizationId, string $orderId): PurchaseOrder
    {
        $order = PurchaseOrder::query()
            ->where('organization_id', $organizationId)
            ->where('id', $orderId)
            ->lockForUpdate()
            ->first();

        if ($order === null) {
            throw new PurchaseDomainException(
                'purchase.order_not_found',
                'Commande fournisseur introuvable pour l’organisation active.',
                404
            );
        }

        return $order;
    }

    private function recordHistory(
        string $organizationId,
        string $orderId,
        ?PurchaseOrderStatus $from,
        PurchaseOrderStatus $to,
        int $actorId,
        ?string $reason = null,
    ): void {
        PurchaseOrderStatusHistory::create([
            'organization_id' => $organizationId,
            'purchase_order_id' => $orderId,
            'from_status' => $from?->value,
            'to_status' => $to->value,
            'actor_id' => $actorId,
            'reason' => $reason,
            'created_at' => now(),
        ]);
    }

    private function nextReference(string $organizationId): string
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['purchase_orders:'.$organizationId]);
        }

        $prefix = 'PO-'.now()->format('Y').'-';
        $last = PurchaseOrder::query()
            ->where('organization_id', $organizationId)
            ->where('reference', 'like', $prefix.'%')
            ->max('reference');

        $next = $last === null ? 1 : ((int) substr((string) $last, strlen($prefix))) + 1;

        return $prefix.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }
}
