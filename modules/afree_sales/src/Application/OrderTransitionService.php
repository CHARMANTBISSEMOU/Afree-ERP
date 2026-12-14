<?php
declare(strict_types=1);

namespace Afree\Sales\Application;

use Afree\Sales\Contracts\Dto\OrderStatus as PublicOrderStatus;
use Afree\Sales\Contracts\Exceptions\SalesException;
use Afree\Sales\Domain\Order\OrderStateMachine;
use Afree\Sales\Domain\Order\OrderStatus as DomainOrderStatus;
use DomainException;

final class OrderTransitionService
{
    /**
     * Retourne le nouvel état, ou null si c'est une répétition sans effet.
     *
     * @throws SalesException sales.conflict si la transition est interdite.
     */
    public static function transition(PublicOrderStatus $from, PublicOrderStatus $to): ?PublicOrderStatus
    {
        try {
            $result = OrderStateMachine::transition(
                DomainOrderStatus::from($from->value),
                DomainOrderStatus::from($to->value)
            );
        } catch (DomainException $e) {
            throw SalesException::conflict($e->getMessage());
        }

        if ($result === null) {
            return null;
        }

        return PublicOrderStatus::from($result->value);
    }

    public static function canCancel(PublicOrderStatus $from): bool
    {
        return OrderStateMachine::canCancel(
            DomainOrderStatus::from($from->value)
        );
    }
}
