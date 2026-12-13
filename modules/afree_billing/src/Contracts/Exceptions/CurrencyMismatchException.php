<?php

declare(strict_types=1);

namespace Afree\Billing\Contracts\Exceptions;

final class CurrencyMismatchException extends BillingException
{
    public function __construct(
        public readonly string $expectedCurrency,
        public readonly string $actualCurrency,
        string $message = 'La devise de la facture ne correspond pas à celle du paiement.',
    ) {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'billing.payment.currency_mismatch';
    }

    public function httpStatus(): int
    {
        return 422;
    }
}
