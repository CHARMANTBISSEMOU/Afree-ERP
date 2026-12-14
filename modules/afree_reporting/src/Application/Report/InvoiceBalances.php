<?php

declare(strict_types=1);

namespace Afree\Reporting\Application\Report;

use Afree\Billing\Contracts\Services\InvoiceQuery;
use Afree\Billing\Contracts\Services\PaymentQuery;
use Illuminate\Support\Facades\DB;

final class InvoiceBalances
{
    /** @return array{number: ?string, customer: ?string, status: string, paid: int, outstanding: int} */
    public function read(string $organizationId, string $invoiceId, string $currency, int $invoiced): array
    {
        $invoice = app()->bound(InvoiceQuery::class) ? app(InvoiceQuery::class)->findById($organizationId, $invoiceId) : null;
        $paid = app()->bound(PaymentQuery::class) ? app(PaymentQuery::class)->totalPaidForInvoice($organizationId, $invoiceId) : 0;
        $credits = (int) DB::table('reporting_fact_credits')->where('organization_id', $organizationId)
            ->where('invoice_id', $invoiceId)->where('currency', $currency)->sum('amount');
        $status = $invoice?->status ?? 'issued';

        return [
            'number' => $invoice?->number,
            'customer' => $invoice?->customerName,
            'status' => $status,
            'paid' => $paid,
            'outstanding' => in_array($status, ['cancelled', 'paid'], true) ? 0 : max(0, $invoiced - $paid - $credits),
        ];
    }
}
