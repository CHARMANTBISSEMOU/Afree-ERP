<?php

declare(strict_types=1);

namespace Afree\Billing\Infrastructure\Repositories;

use Afree\Billing\Contracts\Dto\InvoiceSummary;
use Afree\Billing\Contracts\Services\InvoiceQuery;
use Afree\Billing\Infrastructure\Models\BillingInvoice;

final class EloquentInvoiceQuery implements InvoiceQuery
{
    public function findById(string $organizationId, string $invoiceId): ?InvoiceSummary
    {
        $invoice = BillingInvoice::query()
            ->where('organization_id', $organizationId)
            ->whereKey($invoiceId)
            ->first();

        return $invoice === null ? null : $this->toSummary($invoice);
    }

    public function findByDelivery(string $organizationId, string $deliveryId): ?InvoiceSummary
    {
        $invoice = BillingInvoice::query()
            ->where('organization_id', $organizationId)
            ->where('delivery_note_id', $deliveryId)
            ->first();

        return $invoice === null ? null : $this->toSummary($invoice);
    }

    /** @return list<InvoiceSummary> */
    public function listForCustomer(string $organizationId, string $customerId, int $limit = 100): array
    {
        return BillingInvoice::query()
            ->where('organization_id', $organizationId)
            ->where('customer_id', $customerId)
            ->orderByDesc('created_at')
            ->limit(max(1, min($limit, 500)))
            ->get()
            ->map(fn (BillingInvoice $invoice): InvoiceSummary => $this->toSummary($invoice))
            ->all();
    }

    private function toSummary(BillingInvoice $invoice): InvoiceSummary
    {
        return new InvoiceSummary(
            id: (string) $invoice->id,
            organizationId: (string) $invoice->organization_id,
            customerId: (string) $invoice->customer_id,
            customerName: $invoice->customer_name,
            orderId: $invoice->order_id,
            number: $invoice->number,
            source: (string) $invoice->source,
            status: (string) $invoice->status,
            currency: (string) $invoice->currency,
            subtotalAmount: (int) $invoice->subtotal_amount,
            taxAmount: (int) $invoice->tax_amount,
            totalAmount: (int) $invoice->total_amount,
            issueDate: $invoice->issue_date?->toDateString(),
            dueDate: $invoice->due_date?->toDateString(),
        );
    }

    public function countForCustomer(string $organizationId, string $customerId): int
    {
        return BillingInvoice::query()
            ->where('organization_id', $organizationId)
            ->where('customer_id', $customerId)
            ->count();
    }
}
