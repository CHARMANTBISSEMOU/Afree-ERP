<?php

declare(strict_types=1);

namespace Afree\Billing\Contracts\Exceptions;

final class CustomerMismatchException extends BillingException
{
    public function __construct(
        public readonly string $expectedCustomerId,
        public readonly string $actualCustomerId,
        string $message = 'La facture appartient à un autre client.',
    ) {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'billing.payment.customer_mismatch';
    }

    public function httpStatus(): int
    {
        return 422;
    }
}
