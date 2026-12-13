<?php

declare(strict_types=1);

namespace Afree\Billing\Http\Resources;

use Afree\Billing\Contracts\Dto\ReceivableSummary;
use Afree\Billing\Domain\Money;

final class ReceivableResource
{
    /** @return array<string, mixed> */
    public static function make(ReceivableSummary $receivable): array
    {
        return [
            'invoice_id' => $receivable->invoiceId,
            'organization_id' => $receivable->organizationId,
            'invoice_number' => $receivable->invoiceNumber,
            'customer_id' => $receivable->customerId,
            'customer_name' => $receivable->customerName,
            'customer_reference' => $receivable->customerReference,
            'currency' => $receivable->currency,
            'status' => $receivable->status,
            'total_amount' => $receivable->totalAmount,
            'paid_amount' => $receivable->paidAmount,
            'balance_amount' => $receivable->balanceAmount,
            'balance_formatted' => Money::format($receivable->balanceAmount, $receivable->currency),
            'issued_at' => $receivable->issuedAt,
            'due_date' => $receivable->dueDate,
            'is_overdue' => $receivable->isOverdue,
            'days_overdue' => $receivable->daysOverdue,
        ];
    }
}
