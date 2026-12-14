<?php

declare(strict_types=1);

namespace Afree\Reporting\Listeners;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Inventory\Contracts\Events\StockMovementRecorded;
use Afree\Reporting\ReportingServiceProvider;
use Afree\Reporting\Testing\FakeStockMovementRecorded;
use Illuminate\Support\Facades\DB;

final class RecordStockMovementRecorded
{
    public function __construct(private readonly ModuleLifecycle $modules) {}

    public function handle(FakeStockMovementRecorded|StockMovementRecorded $event): void
    {
        $real = $event instanceof StockMovementRecorded;
        if ($real) {
            $active = $this->modules->activeModuleIds($event->organizationId);
            if (! in_array(ReportingServiceProvider::CATALOG_ID, $active, true)
                || ! in_array('afree_inventory', $active, true)) {
                return;
            }
        }

        // Le contrat de Stocks n'a ni identifiant d'événement ni date : le mouvement
        // sert d'identifiant, et la date enregistrée est celle de la réception.
        $eventId = $real ? $event->movementId : $event->eventId;
        $itemId = $real ? $event->productId : $event->itemId;
        $occurredAt = $real ? now()->utc() : $event->occurredAt;

        // La trace et le fait réussissent ensemble ou échouent ensemble.
        DB::transaction(function () use ($event, $real, $eventId, $itemId, $occurredAt): void {
            $new = DB::table('reporting_ingestion_traces')->insertOrIgnore([
                'organization_id' => $event->organizationId,
                'event_id' => $eventId,
                'processed_at' => now(),
            ]);

            if ($new === 0) {
                return; // événement déjà traité
            }

            DB::table('reporting_fact_stock_movements')->insertOrIgnore([
                'organization_id' => $event->organizationId,
                'event_id' => $eventId,
                'movement_id' => $event->movementId,
                'item_id' => $itemId,
                'quantity' => $event->quantity,
                'occurred_at' => $occurredAt,
                'movement_type' => $real ? $event->type : null,
                'warehouse_id' => $real ? $event->warehouseId : null,
            ]);
        });
    }
}
