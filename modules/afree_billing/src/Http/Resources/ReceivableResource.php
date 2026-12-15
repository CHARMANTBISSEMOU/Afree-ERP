<?php

declare(strict_types=1);

namespace Afree\Billing\Http\Resources;

use Afree\Billing\Contracts\Dto\ReceivableSummary;
use Afree\Billing\Domain\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property-read ReceivableSummary $resource */
final class ReceivableResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $item = $this->resource;

        return [
            'invoice_id' => $item->invoiceId,
            'organization_id' => $item->organizationId,
            'invoice_number' => $item->invoiceNumber,
            'customer_id' => $item->customerId,
            'customer_name' => $item->customerName,
            'currency' => $item->currency,
            'status' => $item->status,
            'total_amount' => $item->totalAmount,
            'paid_amount' => $item->paidAmount,
            'balance_amount' => $item->balanceAmount,
            'balance' => Money::toDecimalString($item->balanceAmount, $item->currency),
            'balance_formatted' => Money::format($item->balanceAmount, $item->currency),
            'issue_date' => $item->issueDate,
            'due_date' => $item->dueDate,
            'is_overdue' => $item->isOverdue,
            'days_overdue' => $item->daysOverdue,
        ];
    }
}
