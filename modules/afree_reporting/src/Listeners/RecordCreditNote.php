<?php

declare(strict_types=1);

namespace Afree\Reporting\Listeners;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Billing\Contracts\Events\CreditNoteIssued;
use Afree\Reporting\ReportingServiceProvider;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class RecordCreditNote
{
    public function __construct(private readonly ModuleLifecycle $modules) {}

    public function handle(CreditNoteIssued $event): void
    {
        $active = $this->modules->activeModuleIds($event->organizationId);
        if (! in_array(ReportingServiceProvider::CATALOG_ID, $active, true)
            || ! in_array('afree_billing', $active, true)) {
            return;
        }

        DB::transaction(function () use ($event): void {
            if (DB::table('reporting_ingestion_traces')->insertOrIgnore([
                'organization_id' => $event->organizationId,
                'event_id' => $event->eventId,
                'processed_at' => now(),
            ]) === 0) {
                return;
            }

            DB::table('reporting_fact_credits')->insertOrIgnore([
                'organization_id' => $event->organizationId,
                'credit_note_id' => $event->creditNoteId,
                'invoice_id' => $event->invoiceId,
                'currency' => $event->currency,
                'amount' => $event->amount,
                'occurred_at' => Carbon::parse($event->occurredAt)->utc()->format('Y-m-d H:i:s'),
            ]);
        });
    }
}
