<?php

declare(strict_types=1);

namespace Afree\Reporting\Listeners;

use Afree\Reporting\Testing\FakeOrderValidated;
use Illuminate\Support\Facades\DB;

final class RecordOrderValidated
{
    public function handle(FakeOrderValidated $event): void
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

            DB::table('reporting_fact_sales')->insertOrIgnore([
                'organization_id' => $event->organizationId,
                'event_id' => $event->eventId,
                'order_id' => $event->orderId,
                'amount' => $event->amount,
                'currency' => $event->currency,
                'occurred_at' => $event->occurredAt,
            ]);
        });
    }
}
