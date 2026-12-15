<?php

declare(strict_types=1);

namespace Afree\Reporting\Listeners;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Reporting\Domain\Report\ReportCurrency;
use Afree\Reporting\ReportingServiceProvider;
use Afree\Reporting\Testing\FakeOrderValidated;
use Afree\Sales\Contracts\Events\OrderValidated;
use Afree\Sales\Contracts\Services\OrderQuery;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class RecordOrderValidated
{
    public function __construct(private readonly ModuleLifecycle $modules) {}

    public function handle(FakeOrderValidated|OrderValidated $event): void
    {
        $reference = null;
        if ($event instanceof OrderValidated) {
            $active = $this->modules->activeModuleIds($event->organizationId);
            if (! in_array(ReportingServiceProvider::CATALOG_ID, $active, true)
                || ! in_array('afree_sales', $active, true)
                || ! app()->bound(OrderQuery::class)) {
                return;
            }

            $order = app(OrderQuery::class)->find($event->organizationId, $event->orderId);
            $currency = $order->currency;
            $amount = ReportCurrency::minorUnits($order->totalInclTax, $currency);
            $reference = $order->number;
        } else {
            $currency = $event->currency;
            $amount = $event->amount;
        }

        // La trace et le fait réussissent ensemble ou échouent ensemble.
        DB::transaction(function () use ($event, $currency, $amount, $reference): void {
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
                'amount' => $amount,
                'currency' => $currency,
                'order_reference' => $reference,
                'occurred_at' => Carbon::parse($event->occurredAt)->utc()->format('Y-m-d H:i:s'),
            ]);
        });
    }
}
