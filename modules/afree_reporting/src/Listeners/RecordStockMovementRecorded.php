<?php

declare(strict_types=1);

namespace Afree\Reporting\Listeners;

use Afree\Reporting\Testing\FakeStockMovementRecorded;
use Illuminate\Support\Facades\DB;

final class RecordStockMovementRecorded
{
    public function handle(FakeStockMovementRecorded $event): void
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

            DB::table('reporting_fact_stock_movements')->insertOrIgnore([
                'organization_id' => $event->organizationId,
                'event_id' => $event->eventId,
                'movement_id' => $event->movementId,
                'item_id' => $event->itemId,
                'quantity' => $event->quantity,
                'occurred_at' => $event->occurredAt,
            ]);
        });
    }
}
