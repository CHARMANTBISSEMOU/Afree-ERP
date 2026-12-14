<?php

declare(strict_types=1);

namespace Afree\Purchase\Domain;

/**
 * États possibles d'une commande fournisseur.
 */
enum PurchaseOrderStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case PendingApproval = 'pending_approval';
    case Open = 'open';
    case PartiallyReceived = 'partially_received';
    case Received = 'received';
    case Cancelled = 'cancelled';

    /**
     * Transitions autorisées depuis l'état courant.
     *
     * @return list<self>
     */
    public function allowedNext(): array
    {
        return match ($this) {
            self::Draft => [self::Submitted, self::Cancelled],
            self::Submitted => [self::PendingApproval, self::Open, self::Cancelled],
            self::PendingApproval => [self::Open, self::Cancelled],
            self::Open => [self::PartiallyReceived, self::Received, self::Cancelled],
            self::PartiallyReceived => [self::PartiallyReceived, self::Received, self::Cancelled],
            self::Received, self::Cancelled => [],
        };
    }

    public function isFinal(): bool
    {
        return $this->allowedNext() === [];
    }

    public function isReceivable(): bool
    {
        return $this === self::Open || $this === self::PartiallyReceived;
    }

    public function isEditable(): bool
    {
        return $this === self::Draft;
    }
}
