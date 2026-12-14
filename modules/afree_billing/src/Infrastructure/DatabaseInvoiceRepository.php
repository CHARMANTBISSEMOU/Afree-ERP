<?php

declare(strict_types=1);

namespace Afree\Billing\Infrastructure;

use Afree\Billing\Application\Ports\InvoiceWriter;
use Afree\Billing\Contracts\Dto\InvoiceData;
use Afree\Billing\Contracts\Services\InvoiceQuery;
use Afree\Partners\Contracts\Dto\CustomerSummary;
use Afree\Sales\Contracts\Dto\LineData;
use Afree\Sales\Contracts\Dto\OrderData;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use UnexpectedValueException;

final class DatabaseInvoiceRepository implements InvoiceQuery, InvoiceWriter
{
    public function find(string $organizationId, string $invoiceId): ?InvoiceData
    {
        $row = DB::table('billing_invoices')
            ->where('organization_id', $organizationId)
            ->where('id', $invoiceId)
            ->first();

        return $row === null ? null : $this->toData($row);
    }

    public function findForOrder(string $organizationId, string $orderId): ?InvoiceData
    {
        $row = DB::table('billing_invoices')
            ->where('organization_id', $organizationId)
            ->where('order_id', $orderId)
            ->first();

        return $row === null ? null : $this->toData($row);
    }

    public function createFromOrder(OrderData $order, CustomerSummary $customer): array
    {
        $lines = array_map(static function (mixed $line): array {
            if (! $line instanceof LineData) {
                throw new UnexpectedValueException('Une commande contient une ligne invalide.');
            }

            return [
                'line_id' => $line->lineId,
                'product_id' => $line->productId,
                'sku' => $line->sku,
                'label' => $line->label,
                'type' => $line->type,
                'unit' => $line->unit,
                'quantity' => $line->quantity,
                'unit_price' => $line->unitPrice,
                'discount_percent' => $line->discountPercent,
                'tax_rate' => $line->taxRate,
                'total_excl_tax' => $line->totalExclTax,
                'total_tax' => $line->totalTax,
                'total_incl_tax' => $line->totalInclTax,
            ];
        }, $order->lines);

        $address = $customer->billingAddress === null ? null : [
            'line1' => $customer->billingAddress->line1,
            'line2' => $customer->billingAddress->line2,
            'city' => $customer->billingAddress->city,
            'region' => $customer->billingAddress->region,
            'postal_code' => $customer->billingAddress->postalCode,
            'country' => $customer->billingAddress->country,
        ];
        $id = (string) Str::uuid7();
        $number = 'FAC-'.$order->number;

        $inserted = DB::table('billing_invoices')->insertOrIgnore([
            'id' => $id,
            'organization_id' => $order->organizationId,
            'order_id' => $order->id,
            'customer_id' => $customer->id,
            'source' => 'sales_order',
            'number' => $number,
            'order_number' => $order->number,
            'status' => 'issued',
            'customer_name' => $customer->name,
            'customer_tax_id' => $customer->taxId,
            'billing_address' => $address === null ? null : json_encode($address, JSON_THROW_ON_ERROR),
            'currency' => $order->currency,
            'subtotal_amount' => $order->totalExclTax,
            'tax_amount' => $order->totalTax,
            'total_amount' => $order->totalInclTax,
            'lines' => json_encode($lines, JSON_THROW_ON_ERROR),
            'issue_date' => now()->toDateString(),
            'due_date' => $customer->paymentTermDays === null ? null : now()->addDays($customer->paymentTermDays)->toDateString(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $invoice = $this->findForOrder($order->organizationId, $order->id);
        if ($invoice === null) {
            throw new UnexpectedValueException('La facture n’a pas pu être enregistrée.');
        }

        return ['invoice' => $invoice, 'created' => $inserted === 1];
    }

    private function toData(object $row): InvoiceData
    {
        return new InvoiceData(
            id: $row->id,
            organizationId: $row->organization_id,
            orderId: $row->order_id,
            customerId: $row->customer_id,
            number: $row->number,
            orderNumber: $row->order_number,
            status: $row->status,
            customerName: $row->customer_name,
            customerTaxId: $row->customer_tax_id,
            billingAddress: $row->billing_address === null ? null : json_decode($row->billing_address, true, 512, JSON_THROW_ON_ERROR),
            currency: $row->currency,
            subtotalAmount: $row->subtotal_amount,
            taxAmount: $row->tax_amount,
            totalAmount: $row->total_amount,
            lines: json_decode($row->lines, true, 512, JSON_THROW_ON_ERROR),
            issueDate: $row->issue_date,
            dueDate: $row->due_date,
        );
    }
}
