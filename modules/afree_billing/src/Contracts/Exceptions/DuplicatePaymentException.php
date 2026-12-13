<?php

declare(strict_types=1);

namespace Afree\Billing\Contracts\Exceptions;

final class DuplicatePaymentException extends BillingException
{
    public function __construct(
        public readonly string $idempotencyKey,
        public readonly ?string $existingPaymentId = null,
        string $message = 'Un paiement avec cette clé de réessai existe déjà.',
    ) {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'billing.payment.duplicate';
    }
}
