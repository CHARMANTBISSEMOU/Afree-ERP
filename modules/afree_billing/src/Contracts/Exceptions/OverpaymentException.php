<?php

declare(strict_types=1);

namespace Afree\Billing\Contracts\Exceptions;

final class OverpaymentException extends BillingException
{
    public function __construct(
        string $message,
        public readonly ?string $invoiceId = null,
        public readonly ?int $requestedAmount = null,
        public readonly ?int $availableAmount = null,
    ) {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'billing.payment.overpayment';
    }
}
