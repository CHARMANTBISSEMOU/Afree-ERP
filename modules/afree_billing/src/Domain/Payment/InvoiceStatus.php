<?php

declare(strict_types=1);

namespace Afree\Billing\Domain\Payment;

enum InvoiceStatus: string
{
    case Draft = 'draft';
    case Issued = 'issued';
    case PartiallyPaid = 'partially_paid';
    case Paid = 'paid';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Brouillon',
            self::Issued => 'Émise',
            self::PartiallyPaid => 'Partiellement payée',
            self::Paid => 'Payée',
            self::Cancelled => 'Annulée',
        };
    }

    public function isPayable(): bool
    {
        return $this === self::Issued || $this === self::PartiallyPaid;
    }

    public static function resolveForAmounts(int $totalAmount, int $paidAmount): self
    {
        $balance = max(0, $totalAmount - $paidAmount);
        if ($balance === 0) {
            return self::Paid;
        }

        return $paidAmount > 0 ? self::PartiallyPaid : self::Issued;
    }
}
