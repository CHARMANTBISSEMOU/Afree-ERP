<?php

declare(strict_types=1);

namespace Afree\Billing\Domain\Payment;

enum InvoiceStatus: string
{
    case Draft = 'draft';
    case Issued = 'issued';
    case PartiallyPaid = 'partially_paid';
    case Paid = 'paid';
    case PartiallyCredited = 'partially_credited';
    case Credited = 'credited';
    case Settled = 'settled';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Brouillon',
            self::Issued => 'Émise',
            self::PartiallyPaid => 'Partiellement payée',
            self::Paid => 'Payée',
            self::PartiallyCredited => 'Partiellement compensée par un avoir',
            self::Credited => 'Entièrement compensée par un avoir',
            self::Settled => 'Réglée par paiement et avoir',
            self::Cancelled => 'Annulée',
        };
    }

    public function isPayable(): bool
    {
        return $this === self::Issued || $this === self::PartiallyPaid || $this === self::PartiallyCredited;
    }

    public static function resolveForAmounts(int $totalAmount, int $paidAmount, int $creditedAmount = 0): self
    {
        $balance = max(0, $totalAmount - $paidAmount - $creditedAmount);
        if ($balance === 0) {
            if ($paidAmount > 0 && $creditedAmount > 0) {
                return self::Settled;
            }

            return $creditedAmount > 0 ? self::Credited : self::Paid;
        }

        if ($creditedAmount > 0) {
            return self::PartiallyCredited;
        }

        return $paidAmount > 0 ? self::PartiallyPaid : self::Issued;
    }
}
