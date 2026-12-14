<?php

declare(strict_types=1);

namespace Afree\Sales\Infrastructure\Repositories;

use Afree\Sales\Contracts\Dto\BillingStatus;
use Afree\Sales\Contracts\Dto\LineData;
use Afree\Sales\Contracts\Dto\OrderData;
use Afree\Sales\Contracts\Dto\OrderStatus;
use Afree\Sales\Contracts\Exceptions\SalesException;
use Afree\Sales\Contracts\Services\OrderQuery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class DatabaseOrderQuery implements OrderQuery
{
    public function find(string $organizationId, string $id): OrderData
    {
        if (! Str::isUuid($id) || ! Str::isUuid($organizationId)) {
            throw SalesException::notFound();
        }

        $order = DB::table('sales_orders')->where('organization_id', $organizationId)->where('id', $id)->first();
        if ($order === null) {
            throw SalesException::notFound();
        }

        $rows = DB::table('sales_order_lines')->where('organization_id', $organizationId)
            ->where('order_id', $id)->orderBy('position')->get();
        $lines = $rows->map(static fn ($row): LineData => new LineData(
            $row->id, $row->product_id, $row->sku_snapshot, $row->label_snapshot,
            $row->type_snapshot, $row->unit_snapshot, (string) $row->quantity,
            (string) $row->unit_price_snapshot, (string) $row->discount_percent,
            (string) $row->tax_rate_snapshot, (string) $row->line_subtotal,
            (string) $row->line_tax, (string) $row->line_total,
        ))->all();

        return new OrderData(
            $order->id, $order->organization_id, $order->number, $order->customer_id,
            $order->quote_id, OrderStatus::from($order->status),
            BillingStatus::tryFrom($order->billing_status ?? '') ?? BillingStatus::NotInvoiced,
            $order->currency, (string) $order->subtotal, (string) $order->tax_total,
            (string) $order->total, $lines,
            $rows->mapWithKeys(static fn ($row): array => [$row->id => (string) $row->delivered_quantity])->all(),
        );
    }
}
