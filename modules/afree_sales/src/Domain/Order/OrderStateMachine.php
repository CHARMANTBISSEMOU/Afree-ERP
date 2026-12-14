<?php
declare(strict_types=1);

namespace Afree\Sales\Domain\Order;

use DomainException;

final class OrderStateMachine
{
    /**
     * Retourne l'état cible, ou null si l'opération est une répétition sans effet.
     *
     * @throws DomainException si la transition est interdite.
     */
    public static function transition(OrderStatus $from, OrderStatus $to): ?OrderStatus
    {
        if ($from === $to && $from !== OrderStatus::PartiallyDelivered) {
            return null;
        }
        if (!in_array($to, $from->allowedNext(), true)) {
            throw new DomainException(sprintf(
                'Transition interdite : %s vers %s.',
                $from->value,
                $to->value
            ));
        }
        return $to;
    }

    public static function canCancel(OrderStatus $from): bool
    {
        return in_array(OrderStatus::Cancelled, $from->allowedNext(), true);
    }
}
