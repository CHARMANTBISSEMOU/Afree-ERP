<?php

declare(strict_types=1);

namespace Afree\Reporting\Listeners;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Billing\Contracts\Events\PaymentReceived;
use Afree\Reporting\ReportingServiceProvider;
use Afree\Reporting\Testing\FakePaymentReceived;
use Illuminate\Support\Facades\DB;

final class RecordPaymentReceived
{
    public function __construct(private readonly ModuleLifecycle $modules) {}

    public function handle(FakePaymentReceived|PaymentReceived $event): void
    {
        $real = $event instanceof PaymentReceived;
        if ($real) {
            $active = $this->modules->activeModuleIds($event->organizationId);
            if (! in_array(ReportingServiceProvider::CATALOG_ID, $active, true)
                || ! in_array('afree_billing', $active, true)) {
                return;
            }
        }

        $allocations = $real ? $event->allocations : [];
        $invoiceIds = array_unique(array_map(static fn ($item): string => $item->invoiceId, $allocations));
        $invoiceId = $real ? (count($invoiceIds) === 1 && $event->unallocatedAmount === 0 ? reset($invoiceIds) : null) : $event->invoiceId;

        // La trace et le fait réussissent ensemble ou échouent ensemble.
        DB::transaction(function () use ($event, $allocations, $invoiceId): void {
            $new = DB::table('reporting_ingestion_traces')->insertOrIgnore([
                'organization_id' => $event->organizationId,
                'event_id' => $event->eventId,
                'processed_at' => now(),
            ]);

            if ($new === 0) {
                return; // événement déjà traité
            }

            $inserted = DB::table('reporting_fact_payments')->insertOrIgnore([
                'organization_id' => $event->organizationId,
                'event_id' => $event->eventId,
                'payment_id' => $event->paymentId,
                'invoice_id' => $invoiceId,
                'amount' => $event->amount,
                'currency' => $event->currency,
                'occurred_at' => $event->occurredAt,
            ]);

            if ($inserted === 0) {
                return; // paiement déjà compté sous un autre identifiant d’événement
            }

            foreach ($allocations as $allocation) {
                DB::table('reporting_fact_payment_allocations')->insert([
                    'organization_id' => $event->organizationId,
                    'payment_id' => $event->paymentId,
                    'allocation_id' => $allocation->allocationId,
                    'invoice_id' => $allocation->invoiceId,
                    'amount' => $allocation->amount,
                ]);
            }
        });
    }
}
