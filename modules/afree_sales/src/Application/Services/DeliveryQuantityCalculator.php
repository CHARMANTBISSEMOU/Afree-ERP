<?php

declare(strict_types=1);

namespace Afree\Sales\Application\Services;

use Afree\Sales\Contracts\Dto\Decimal;
use Afree\Sales\Contracts\Dto\OrderData;
use Afree\Sales\Contracts\Dto\OrderStatus;
use Afree\Sales\Contracts\Exceptions\SalesException;

final class DeliveryQuantityCalculator
{
    /**
     * Calcule les quantités livrables pour chaque ligne.
     *
     * @param array<string, string> $quantities Quantités demandées par lineId.
     * @return array<string, array{ordered:string, delivered:string, remaining:string, to_deliver:string}>
     */
    public function calculate(OrderData $order, array $quantities): array
    {
        if ($quantities === []) {
            throw SalesException::conflict(
                'Une livraison doit contenir au moins une quantité.'
            );
        }
        if (! in_array($order->status, [
            OrderStatus::Validated,
            OrderStatus::PartiallyDelivered,
        ], true)) {
            throw SalesException::conflict(
                'La commande doit être validée pour être livrée.'
            );
        }

        $lines = [];

        foreach ($order->lines as $line) {
            $lines[$line->lineId] = $line;
        }

        foreach ($quantities as $lineId => $quantity) {
            if (! isset($lines[$lineId])) {
                throw SalesException::conflict(
                    'Une ligne demandée ne fait pas partie de cette commande.'
                );
            }

            try {
                Decimal::assert($quantity);
            } catch (\InvalidArgumentException) {
                throw SalesException::conflict(
                    'Saisissez une quantité supérieure à zéro, avec au plus quatre décimales.'
                );
            }

            if ($this->compare($quantity, '0') <= 0) {
                throw SalesException::conflict(
                    'La quantité à livrer doit être supérieure à zéro.'
                );
            }
        }

        $result = [];

        foreach ($lines as $lineId => $line) {
            $ordered = $line->quantity;
            $delivered = $order->deliveredQuantities[$lineId] ?? '0';
            Decimal::assert($delivered);

            if ($this->compare($delivered, $ordered) > 0) {
                throw SalesException::conflict(
                    'La quantité déjà livrée dépasse la quantité commandée.'
                );
            }

            $remaining = $this->subtract($ordered, $delivered);
            $toDeliver = $quantities[$lineId] ?? '0';

            if ($this->compare($toDeliver, $remaining) > 0) {
                throw SalesException::conflict(
                    'La quantité demandée dépasse la quantité restante à livrer.'
                );
            }

            $result[$lineId] = [
                'ordered' => $ordered,
                'delivered' => $delivered,
                'remaining' => $remaining,
                'to_deliver' => $toDeliver,
            ];
        }

        return $result;
    }

    private function compare(string $a, string $b): int
    {
        $a = $this->toInteger($a);
        $b = $this->toInteger($b);

        if (strlen($a) !== strlen($b)) {
            return strlen($a) <=> strlen($b);
        }

        return strcmp($a, $b) <=> 0;
    }

    private function subtract(string $a, string $b): string
    {
        $a = str_split($this->toInteger($a));
        $b = str_split($this->toInteger($b));

        $borrow = 0;
        $result = [];

        while (count($a) > 0) {
            $digitA = (int) array_pop($a);
            $digitB = count($b) > 0 ? (int) array_pop($b) : 0;

            $digit = $digitA - $digitB - $borrow;
            $borrow = 0;

            if ($digit < 0) {
                $digit += 10;
                $borrow = 1;
            }

            array_unshift($result, (string) $digit);
        }

        return $this->fromInteger(implode('', $result));
    }

    private function toInteger(string $value): string
    {
        Decimal::assert($value);

        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        $digits = ltrim($whole . str_pad($fraction, 4, '0'), '0');

        return $digits === '' ? '0' : $digits;
    }

    private function fromInteger(string $value): string
    {
        $value = str_pad(ltrim($value, '0'), 5, '0', STR_PAD_LEFT);
        $whole = substr($value, 0, -4);
        $fraction = rtrim(substr($value, -4), '0');

        return $fraction === '' ? $whole : $whole . '.' . $fraction;
    }
}