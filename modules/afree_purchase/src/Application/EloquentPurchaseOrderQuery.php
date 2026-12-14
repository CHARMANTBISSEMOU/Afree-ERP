<?php

declare(strict_types=1);

namespace Afree\Purchase\Application;

use Afree\Purchase\Contracts\Dto\PurchaseOrderLineSummary;
use Afree\Purchase\Contracts\Dto\PurchaseOrderSummary;
use Afree\Purchase\Contracts\Services\PurchaseOrderQuery;
use Afree\Purchase\Domain\MoneyCalculator;
use Afree\Purchase\Infrastructure\Models\PurchaseOrder;
use Afree\Purchase\Infrastructure\Models\PurchaseOrderLine;

/**
 * Implémentation Eloquent du contrat public de consultation des commandes fournisseurs.
 */
final class EloquentPurchaseOrderQuery implements PurchaseOrderQuery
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
}
