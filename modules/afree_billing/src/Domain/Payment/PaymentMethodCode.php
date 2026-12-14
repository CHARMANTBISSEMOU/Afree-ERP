<?php

declare(strict_types=1);

namespace Afree\Billing\Domain\Payment;

enum PaymentMethodCode: string
{
    case Cash = 'cash';
    case BankTransfer = 'bank_transfer';
    case Check = 'check';
    case MobileMoney = 'mobile_money';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Espèces',
            self::BankTransfer => 'Virement bancaire',
            self::Check => 'Chèque',
            self::MobileMoney => 'Mobile Money',
        };
    }

    public function requiresReference(): bool
    {
        return match ($this) {
            self::Cash => false,
            self::BankTransfer, self::Check, self::MobileMoney => true,
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
