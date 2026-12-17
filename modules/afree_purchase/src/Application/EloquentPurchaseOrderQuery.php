<?php

declare(strict_types=1);

namespace Afree\Purchase\Application;

use Afree\Purchase\Contracts\Dto\PurchaseOrderLineSummary;
use Afree\Purchase\Contracts\Dto\PurchaseOrderSummary;
use Afree\Purchase\Contracts\Services\PurchaseOrderQuery;
use Afree\Purchase\Contracts\Services\SupplierOrderHistory;
use Afree\Purchase\Domain\MoneyCalculator;
use Afree\Purchase\Infrastructure\Models\PurchaseOrder;
use Afree\Purchase\Infrastructure\Models\PurchaseOrderLine;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Implémentation Eloquent du contrat public de consultation des commandes fournisseurs.
 */
final class EloquentPurchaseOrderQuery implements PurchaseOrderQuery, SupplierOrderHistory
{
    public function findById(string $organizationId, string $orderId): ?PurchaseOrderSummary
    {
        $order = PurchaseOrder::query()
            ->where('organization_id', $organizationId)
            ->where('id', $orderId)
            ->with('lines')
            ->first();

        if ($order === null) {
            return null;
        }

        return new PurchaseOrderSummary(
            id: $order->id,
            organizationId: $order->organization_id,
            reference: $order->reference,
            supplierId: $order->supplier_id,
            supplierName: $order->supplier_name_snapshot,
            status: $order->status->value,
            currency: (string) $order->currency,
            totalExclTax: MoneyCalculator::format((string) $order->total_excl_tax, 2),
            totalTax: MoneyCalculator::format((string) $order->total_tax, 2),
            totalInclTax: MoneyCalculator::format((string) $order->total_incl_tax, 2),
            expectedDeliveryDate: $order->expected_delivery_date?->toDateString(),
            paymentTermId: $order->payment_term_id,
            paymentTermDays: $order->payment_term_days !== null ? (int) $order->payment_term_days : null,
            lines: $order->lines->map(static fn (PurchaseOrderLine $l): PurchaseOrderLineSummary => new PurchaseOrderLineSummary(
                id: $l->id,
                lineNumber: $l->line_number,
                productId: $l->product_id,
                productSku: $l->product_sku_snapshot,
                productName: $l->product_name_snapshot,
                unitCode: $l->unit_code,
                orderedQty: MoneyCalculator::format((string) $l->ordered_qty, 3),
                receivedQty: MoneyCalculator::format((string) $l->received_qty, 3),
                remainingQty: MoneyCalculator::format((string) $l->remaining_qty, 3),
                negotiatedUnitPrice: MoneyCalculator::format((string) $l->negotiated_unit_price, 2),
                taxRate: MoneyCalculator::format((string) $l->tax_rate, 4),
                lineTotalExclTax: MoneyCalculator::format((string) $l->line_total_excl_tax, 2),
                lineTotalInclTax: MoneyCalculator::format((string) $l->line_total_incl_tax, 2),
            ))->all(),
        );
    }

    public function listForSupplier(string $organizationId, string $supplierId, int $limit = 10): ?array
    {
        if (! Schema::hasTable('purchase_orders')) {
            return null;
        }

        return DB::table('purchase_orders')
            ->where('organization_id', $organizationId)
            ->where('supplier_id', $supplierId)
            ->orderByDesc('created_at')->orderByDesc('id')->limit(max(1, min($limit, 50)))
            ->get(['id', 'reference', 'status', 'created_at', 'total_incl_tax', 'currency'])
            ->map(static fn (object $row): array => [
                'id' => (string) $row->id,
                'reference' => (string) $row->reference,
                'status' => (string) $row->status,
                'date' => $row->created_at === null ? null : substr((string) $row->created_at, 0, 10),
                'total' => (string) $row->total_incl_tax,
                'currency' => (string) $row->currency,
            ])->all();
    }

    public function countForSupplier(string $organizationId, string $supplierId): int
    {
        return DB::table('purchase_orders')
            ->where('organization_id', $organizationId)
            ->where('supplier_id', $supplierId)
            ->count();
    }
}
