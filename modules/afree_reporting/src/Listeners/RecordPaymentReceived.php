<?php

declare(strict_types=1);

namespace Afree\Reporting\Listeners;

use Afree\Reporting\Testing\FakePaymentReceived;
use Illuminate\Support\Facades\DB;

final class RecordPaymentReceived
{
    public function handle(FakePaymentReceived $event): void
    {
        // La trace et le fait réussissent ensemble ou échouent ensemble.
        DB::transaction(function () use ($event): void {
            $new = DB::table('reporting_ingestion_traces')->insertOrIgnore([
                'organization_id' => $event->organizationId,
                'event_id' => $event->eventId,
                'processed_at' => now(),
            ]);

            if ($new === 0) {
                return; // événement déjà traité
            }

            DB::table('reporting_fact_payments')->insertOrIgnore([
                'organization_id' => $event->organizationId,
                'event_id' => $event->eventId,
                'payment_id' => $event->paymentId,
                'invoice_id' => $event->invoiceId,
                'amount' => $event->amount,
                'currency' => $event->currency,
                'occurred_at' => $event->occurredAt,
            ]);
        });
    }
}
