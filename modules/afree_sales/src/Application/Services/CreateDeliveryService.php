<?php

declare(strict_types=1);

namespace Afree\Sales\Application\Services;

use Afree\Sales\Contracts\Dto\OrderData;
use Afree\Sales\Contracts\Events\OrderDelivered;
use Afree\Sales\Contracts\Exceptions\SalesException;
use Afree\Sales\Contracts\Services\OrderQuery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class CreateDeliveryService
{
    public function __construct(
        private readonly OrderQuery $orders,
        private readonly DeliveryQuantityCalculator $calculator,
    ) {
    }

    /**
     * @param array<string, string> $quantities
     */
    public function create(
        string $organizationId,
        string $orderId,
        array $quantities,
        ?string $notes,
        string $idempotencyKey,
    ): object {
        if (trim($idempotencyKey) === '' || strlen($idempotencyKey) > 120) {
            throw new InvalidArgumentException('Clé d’idempotence invalide.');
        }

        return DB::transaction(function () use (
            $organizationId,
            $orderId,
            $quantities,
            $notes,
            $idempotencyKey
        ): object {
            DB::table('sales_delivery_order_locks')->insertOrIgnore([
                'id' => (string) Str::uuid(),
                'organization_id' => $organizationId,
                'order_id' => $orderId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('sales_delivery_order_locks')
                ->where('organization_id', $organizationId)
                ->where('order_id', $orderId)
                ->lockForUpdate()
                ->first();

            $existing = DB::table('sales_delivery_notes')
                ->where('organization_id', $organizationId)
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing !== null) {
                if ($existing->order_id !== $orderId) {
                    throw SalesException::conflict(
                        'Cette clé d’idempotence est déjà utilisée pour une autre commande.'
                    );
                }

                return $existing;
            }

            $order = $this->orders->find($organizationId, $orderId);

            if ($order->organizationId !== $organizationId || $order->id !== $orderId) {
                throw SalesException::conflict(
                    'La commande retournée ne correspond pas à l’organisation demandée.'
                );
            }
            $order = $this->withRecordedDeliveries($order, $organizationId);
            $calculated = $this->calculator->calculate($order, $quantities);

            $deliveryId = (string) Str::uuid();
            $now = now();

            DB::table('sales_delivery_notes')->insert([
                'id' => $deliveryId,
                'organization_id' => $organizationId,
                'order_id' => $order->id,
                'customer_id' => $order->customerId,
                'delivery_number' => 'BL-'.strtoupper((string) Str::uuid()),
                'idempotency_key' => $idempotencyKey,
                'delivered_at' => $now,
                'notes' => $notes,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            foreach ($order->lines as $line) {
                $quantity = $calculated[$line->lineId]['to_deliver'];

                if ($this->toInteger($quantity) === '0') {
                    continue;
                }

                DB::table('sales_delivery_lines')->insert([
                    'id' => (string) Str::uuid(),
                    'organization_id' => $organizationId,
                    'delivery_note_id' => $deliveryId,
                    'order_line_id' => $line->lineId,
                    'product_id' => $line->productId !== '' ? $line->productId : null,
                    'type' => $line->type,
                    'sku' => $line->sku,
                    'label' => $line->label,
                    'unit' => $line->unit,
                    'quantity' => $quantity,
                    'reservation_reference' => null,
                    'stock_movement_reference' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $complete = true;

            foreach ($calculated as $line) {
                $afterDelivery = $this->subtract(
                    $line['remaining'],
                    $line['to_deliver']
                );

                if ($afterDelivery !== '0') {
                    $complete = false;
                    break;
                }
            }

            event(new OrderDelivered(
                $organizationId,
                $idempotencyKey,
                $order->id,
                $order->customerId,
                $deliveryId,
                $complete,
            ));

            return DB::table('sales_delivery_notes')
                ->where('organization_id', $organizationId)
                ->where('id', $deliveryId)
                ->firstOrFail();
        }, 3);
    }

    private function withRecordedDeliveries(
        OrderData $order,
        string $organizationId
    ): OrderData {
        $delivered = DB::table('sales_delivery_lines as lines')
            ->join('sales_delivery_notes as notes', function ($join): void {
                $join->on('notes.id', '=', 'lines.delivery_note_id')
                    ->on('notes.organization_id', '=', 'lines.organization_id');
            })
            ->where('notes.organization_id', $organizationId)
            ->where('notes.order_id', $order->id)
            ->select('lines.order_line_id as line_id')
            ->selectRaw('SUM(lines.quantity) as delivered_quantity')
            ->groupBy('lines.order_line_id')
            ->pluck('delivered_quantity', 'line_id')
            ->map(static fn ($quantity): string => (string) $quantity)
            ->all();

        return new OrderData(
            id: $order->id,
            organizationId: $order->organizationId,
            number: $order->number,
            customerId: $order->customerId,
            quoteId: $order->quoteId,
            status: $order->status,
            billingStatus: $order->billingStatus,
            currency: $order->currency,
            totalExclTax: $order->totalExclTax,
            totalTax: $order->totalTax,
            totalInclTax: $order->totalInclTax,
            lines: $order->lines,
            deliveredQuantities: $delivered,
        );
    }
    private function toInteger(string $value): string
    {
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        $digits = ltrim($whole.str_pad($fraction, 4, '0'), '0');

        return $digits === '' ? '0' : $digits;
    }

    private function subtract(string $a, string $b): string
    {
        $left = str_split($this->toInteger($a));
        $right = str_split($this->toInteger($b));
        $borrow = 0;
        $result = [];

        while ($left !== []) {
            $x = (int) array_pop($left);
            $y = $right !== [] ? (int) array_pop($right) : 0;
            $digit = $x - $y - $borrow;
            $borrow = 0;

            if ($digit < 0) {
                $digit += 10;
                $borrow = 1;
            }

            array_unshift($result, (string) $digit);
        }

        $digits = implode('', $result);
        $digits = str_pad($digits, 5, '0', STR_PAD_LEFT);
        $whole = substr($digits, 0, -4);
        $fraction = rtrim(substr($digits, -4), '0');

        return $fraction === '' ? $whole : $whole.'.'.$fraction;
    }
}
