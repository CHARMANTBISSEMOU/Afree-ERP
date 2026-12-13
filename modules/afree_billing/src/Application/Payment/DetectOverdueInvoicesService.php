<?php

declare(strict_types=1);

namespace Afree\Billing\Application\Payment;

use Afree\Billing\Contracts\Events\InvoiceOverdue;
use Afree\Billing\Contracts\Services\ReceivablesQuery;
use Afree\Billing\Domain\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Détecte les factures échues non soldées et publie InvoiceOverdue une seule fois par facture.
 */
final class DetectOverdueInvoicesService
{
    public function __construct(private readonly ReceivablesQuery $receivables) {}

    /** @return list<InvoiceOverdue> événements nouvellement publiés */
    public function handle(
        string $organizationId,
        ?string $asOfDate = null,
        ?string $correlationId = null,
    ): array {
        $overdueList = $this->receivables->listOverdue($organizationId, $asOfDate, 1000);
        if ($overdueList === []) {
            return [];
        }

        $correlationId = ($correlationId !== null && trim($correlationId) !== '')
            ? trim($correlationId)
            : (string) Str::uuid7();

        $dispatched = [];

        DB::transaction(function () use ($organizationId, $overdueList, $correlationId, &$dispatched): void {
            $now = now();
            foreach ($overdueList as $receivable) {
                if ($receivable->dueDate === null || $receivable->balanceAmount <= 0) {
                    continue;
                }

                $event = new InvoiceOverdue(
                    organizationId: $organizationId,
                    correlationId: $correlationId,
                    invoiceId: $receivable->invoiceId,
                    invoiceNumber: $receivable->invoiceNumber,
                    customerId: $receivable->customerId,
                    customerName: $receivable->customerName,
                    dueDate: $receivable->dueDate,
                    balanceAmount: $receivable->balanceAmount,
                    balance: Money::toDecimalString($receivable->balanceAmount, $receivable->currency),
                    currency: $receivable->currency,
                    daysOverdue: $receivable->daysOverdue,
                );

                $inserted = DB::table('billing_overdue_notifications')->insertOrIgnore([
                    'id' => (string) Str::uuid7(),
                    'organization_id' => $organizationId,
                    'invoice_id' => $receivable->invoiceId,
                    'event_id' => $event->eventId,
                    'due_date' => $receivable->dueDate,
                    'balance_amount' => $receivable->balanceAmount,
                    'notified_at' => $now,
                ]);

                if ($inserted === 1) {
                    event($event);
                    $dispatched[] = $event;
                }
            }
        }, 3);

        return $dispatched;
    }
}
