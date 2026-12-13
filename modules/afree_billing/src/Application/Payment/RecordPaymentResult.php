<?php

declare(strict_types=1);

namespace Afree\Billing\Application\Payment;

use Afree\Billing\Contracts\Dto\PaymentSummary;

final readonly class RecordPaymentResult
{
    /**
     * @param  list<string>  $paidInvoiceIds
     */
    public function __construct(
        public PaymentSummary $payment,
        public bool $replayed = false,
        public array $paidInvoiceIds = [],
    ) {}
}
