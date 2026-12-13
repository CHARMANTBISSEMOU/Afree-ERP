<?php

declare(strict_types=1);

namespace Afree\Billing\Contracts\Exceptions;

final class InvalidPaymentException extends BillingException
{
    public function errorCode(): string
    {
        return 'billing.payment.invalid';
    }

    public function httpStatus(): int
    {
        return 422;
    }
}
