<?php

declare(strict_types=1);

namespace Afree\Reporting\Listeners;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Billing\Contracts\Events\InvoiceIssued;
use Afree\Reporting\ReportingServiceProvider;
use Afree\Reporting\Testing\FakeInvoiceIssued;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class RecordInvoiceIssued
{
    public function __construct(private readonly ModuleLifecycle $modules) {}

    public function handle(FakeInvoiceIssued|InvoiceIssued $event): void
    {
        $real = $event instanceof InvoiceIssued;
        if ($real) {
            $active = $this->modules->activeModuleIds($event->organizationId);
            if (! in_array(ReportingServiceProvider::CATALOG_ID, $active, true)
                || ! in_array('afree_billing', $active, true)) {
                return;
            }
        }
        // Le vrai événement nomme le montant totalAmount, le fictif amount.
        $amount = $real ? $event->totalAmount : $event->amount;

        // La trace et le fait réussissent ensemble ou échouent ensemble.
        DB::transaction(function () use ($event, $amount): void {
            $new = DB::table('reporting_ingestion_traces')->insertOrIgnore([
                'organization_id' => $event->organizationId,
                'event_id' => $event->eventId,
                'processed_at' => now(),
            ]);

            if ($new === 0) {
                return; // événement déjà traité
            }

            DB::table('reporting_fact_invoices')->insertOrIgnore([
                'organization_id' => $event->organizationId,
                'event_id' => $event->eventId,
                'invoice_id' => $event->invoiceId,
                'amount' => $amount,
                'currency' => $event->currency,
                'occurred_at' => Carbon::parse($event->occurredAt)->utc()->format('Y-m-d H:i:s'),
                'issued_on' => $event instanceof InvoiceIssued ? $event->issueDate : null,
                'invoice_number' => $event instanceof InvoiceIssued ? $event->invoiceNumber : null,
            ]);
        });
    }
}
