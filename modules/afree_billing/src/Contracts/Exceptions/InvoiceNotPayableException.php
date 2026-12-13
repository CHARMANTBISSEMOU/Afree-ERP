<?php

declare(strict_types=1);

namespace Afree\Billing\Contracts\Exceptions;

final class InvoiceNotPayableException extends BillingException
{
    public function __construct(
        public readonly string $invoiceId,
        public readonly string $status,
        string $message = 'Cette facture ne peut pas recevoir d’imputation de paiement.',
    ) {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'billing.invoice.not_payable';
    }
}
