<?php

declare(strict_types=1);

namespace Afree\Sales\Application\Services;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Sales\Contracts\Dto\StockReservationRequest;
use Afree\Sales\Contracts\Events\OrderCancelled;
use Afree\Sales\Contracts\Events\OrderCreated;
use Afree\Sales\Contracts\Events\OrderValidated;
use Afree\Sales\Contracts\Exceptions\InsufficientStockException;
use Afree\Sales\Contracts\Exceptions\SalesException;
use Afree\Sales\Contracts\Exceptions\StockBridgeException;
use Afree\Sales\Contracts\Services\StockBridge;
use Afree\Sales\Domain\Order\OrderStateMachine;
use Afree\Sales\Domain\Order\OrderStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class OrderWorkflow
{
    public function __construct(private readonly ModuleLifecycle $modules) {}

    public function fromQuote(string $organizationId, string $quoteId): string
    {
        return DB::transaction(function () use ($organizationId, $quoteId): string {
            $quote = DB::table('sales_quotes')->where('organization_id', $organizationId)
                ->where('id', $quoteId)->lockForUpdate()->first();
            if ($quote === null) {
                throw SalesException::notFound();
            }
            $existing = DB::table('sales_orders')->where('organization_id', $organizationId)
                ->where('quote_id', $quoteId)->value('id');
            if ($existing !== null) {
                return (string) $existing;
            }
            if ($quote->status !== 'accepted') {
                throw SalesException::conflict('Seul un devis accepté peut devenir une commande.');
            }
            $lines = DB::table('sales_quote_lines')->where('organization_id', $organizationId)
                ->where('quote_id', $quoteId)->orderBy('position')->get();
            if ($lines->isEmpty()) {
                throw SalesException::conflict('Le devis ne contient aucune ligne à commander.');
            }

            $id = (string) Str::uuid();
            $now = now();
            DB::table('sales_orders')->insert([
                'id' => $id, 'organization_id' => $organizationId,
                'number' => 'CMD-'.strtoupper($id), 'quote_id' => $quoteId,
                'customer_id' => $quote->customer_id, 'customer_name' => $quote->customer_name,
                'customer_reference' => $quote->customer_reference, 'customer_tax_id' => $quote->customer_tax_id,
                'billing_address_snapshot' => $quote->billing_address_snapshot,
                'payment_term_days' => $quote->payment_term_days ?? 0,
                'status' => OrderStatus::Draft->value, 'currency' => $quote->currency,
                'subtotal' => $quote->subtotal, 'tax_total' => $quote->tax_total, 'total' => $quote->total,
                'created_at' => $now, 'updated_at' => $now,
            ]);
            foreach ($lines as $line) {
                DB::table('sales_order_lines')->insert([
                    'id' => (string) Str::uuid(), 'organization_id' => $organizationId,
                    'order_id' => $id, 'quote_line_id' => $line->id, 'position' => $line->position,
                    'product_id' => $line->product_id, 'sku_snapshot' => $line->sku_snapshot,
                    'label_snapshot' => $line->label_snapshot, 'type_snapshot' => $line->type_snapshot,
                    'unit_snapshot' => $line->unit_snapshot, 'unit_price_snapshot' => $line->unit_price_snapshot,
                    'quantity' => $line->quantity, 'tax_rate_snapshot' => $line->tax_rate_snapshot,
                    'discount_percent' => $line->discount_percent, 'line_subtotal' => $line->line_subtotal,
                    'line_tax' => $line->line_tax, 'line_total' => $line->line_total,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
            event(new OrderCreated($organizationId, $id, $id, $quote->customer_id, $quoteId));

            return $id;
        }, 3);
    }

    public function validate(string $organizationId, string $orderId, int $userId): void
    {
        DB::transaction(function () use ($organizationId, $orderId, $userId): void {
            $orders = DB::table('sales_orders')->where('organization_id', $organizationId)->where('id', $orderId);
            $order = (clone $orders)->lockForUpdate()->first();
            if ($order === null) {
                throw SalesException::notFound();
            }
            $state = OrderStatus::from($order->status);
            if (in_array($state, [OrderStatus::Validated, OrderStatus::PartiallyDelivered, OrderStatus::Delivered], true)) {
                return;
            }
            if ($state !== OrderStatus::Draft) {
                throw SalesException::conflict('Seule une commande en brouillon peut être validée.');
            }
            OrderStateMachine::transition($state, OrderStatus::Validated);

            $lines = DB::table('sales_order_lines')->where('organization_id', $organizationId)
                ->where('order_id', $orderId)->orderBy('product_id')->orderBy('id')->lockForUpdate()->get();
            if ($lines->isEmpty()) {
                throw SalesException::conflict('La commande ne contient aucune ligne.');
            }

            $stock = null;
            foreach ($lines as $line) {
                if ($line->type_snapshot === 'service') {
                    continue;
                }
                if ($line->type_snapshot !== 'stockable') {
                    throw SalesException::conflict('Le type d’un article de cette commande est inconnu.');
                }
                if (! in_array('afree_inventory', $this->modules->activeModuleIds($organizationId), true)) {
                    throw SalesException::conflict('Activez le module Stocks avant de valider cette commande.');
                }

                $quantity = (string) $line->quantity;
                $requested = (float) $quantity;
                // The existing Sales port takes a float. Never silently change the stored decimal.
                if ($requested <= 0 || !is_finite($requested)
                    || !$this->exactQuantity($quantity, number_format($requested, 3, '.', ''))) {
                    throw SalesException::conflict('La quantité enregistrée ne peut pas être réservée sans arrondi.');
                }
                try {
                    $stock ??= app(StockBridge::class);
                    $reservation = $stock->reserve(new StockReservationRequest(
                        $organizationId, $orderId, $line->id, $line->product_id, $requested, userId: $userId,
                    ));
                } catch (InsufficientStockException $e) {
                    throw SalesException::conflict(sprintf(
                        'Stock insuffisant pour « %s » : %.3f demandé, %.3f disponible. La commande reste en brouillon.',
                        $line->label_snapshot, $e->requested, $e->available,
                    ));
                } catch (StockBridgeException $e) {
                    report($e);
                    throw SalesException::conflict('Impossible de réserver « '.$line->label_snapshot.' ». Vérifiez le stock et l’entrepôt par défaut. La commande reste en brouillon.');
                }

                DB::table('sales_order_lines')->where('organization_id', $organizationId)
                    ->where('order_id', $orderId)->where('id', $line->id)
                    ->update(['reservation_reference' => $reservation->reservationRef, 'updated_at' => now()]);
            }
            $orders->update([
                'status' => OrderStatus::Validated->value, 'validated_at' => now(), 'updated_at' => now(),
            ]);
            event(new OrderValidated($organizationId, $orderId, $orderId, $order->customer_id));
        }, 3);
    }

    public function cancel(string $organizationId, string $orderId, ?string $reason = null): void
    {
        DB::transaction(function () use ($organizationId, $orderId, $reason): void {
            $orders = DB::table('sales_orders')->where('organization_id', $organizationId)->where('id', $orderId);
            $order = (clone $orders)->lockForUpdate()->first();
            if ($order === null) {
                throw SalesException::notFound();
            }
            $state = OrderStatus::from($order->status);
            if ($state === OrderStatus::Cancelled) {
                return;
            }
            if (! OrderStateMachine::canCancel($state)) {
                throw SalesException::conflict('Cette commande ne peut plus être annulée.');
            }

            $references = DB::table('sales_order_lines')->where('organization_id', $organizationId)
                ->where('order_id', $orderId)->whereNotNull('reservation_reference')
                ->whereColumn('delivered_quantity', '<', 'quantity')
                ->orderBy('product_id')->orderBy('id')->lockForUpdate()->pluck('reservation_reference');
            if ($references->isNotEmpty() && ! in_array('afree_inventory', $this->modules->activeModuleIds($organizationId), true)) {
                throw SalesException::conflict('Activez Stocks pour libérer les quantités réservées avant d’annuler.');
            }
            try {
                foreach ($references->unique() as $reference) {
                    app(StockBridge::class)->release($organizationId, $reference, 'annulation_vente');
                }
            } catch (StockBridgeException $e) {
                report($e);
                throw SalesException::conflict('Le stock réservé n’a pas pu être libéré. La commande n’a pas été annulée.');
            }

            $orders->update([
                'status' => OrderStatus::Cancelled->value, 'cancelled_at' => now(),
                'cancel_reason' => $reason, 'updated_at' => now(),
            ]);
            DB::afterCommit(static fn () => event(new OrderCancelled($organizationId, $orderId, $orderId, $order->customer_id)));
        }, 3);
    }

    private function exactQuantity(string $stored, string $formatted): bool
    {
        $canonical = static function (string $value): string {
            [$whole, $decimals] = array_pad(explode('.', $value, 2), 2, '');
            return (ltrim($whole, '0') ?: '0').'.'.rtrim($decimals, '0');
        };

        return $canonical($stored) === $canonical($formatted);
    }

}
