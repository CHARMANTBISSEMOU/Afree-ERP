<?php

declare(strict_types=1);

namespace Afree\Purchase\Domain;

/**
 * Machine à états des commandes fournisseurs.
 */
final class PurchaseOrderStateMachine
{
    /**
     * Valide et retourne l'état cible.
     *
     * @throws PurchaseDomainException Si la transition demandée est interdite.
     */
    public static function transition(PurchaseOrderStatus $from, PurchaseOrderStatus $to): PurchaseOrderStatus
    {
        if (! in_array($to, $from->allowedNext(), true)) {
            throw new PurchaseDomainException(
                'purchase.invalid_status_transition',
                sprintf('Transition de statut interdite : %s vers %s.', $from->value, $to->value),
                422
            );
        }

        return $to;
    }

    public static function canCancel(PurchaseOrderStatus $from): bool
    {
        return in_array(PurchaseOrderStatus::Cancelled, $from->allowedNext(), true);
    }

    public static function canReceive(PurchaseOrderStatus $from): bool
    {
        return $from->isReceivable();
    }
}
