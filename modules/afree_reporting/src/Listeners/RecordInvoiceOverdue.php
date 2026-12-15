<?php

declare(strict_types=1);

namespace Afree\Reporting\Listeners;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Billing\Contracts\Events\InvoiceOverdue;
use Afree\Reporting\Application\Alert\ReviewOverdueInvoices;
use Afree\Reporting\ReportingServiceProvider;
use Illuminate\Support\Facades\DB;

final class RecordInvoiceOverdue
{
    public function __construct(private readonly ModuleLifecycle $modules, private readonly ReviewOverdueInvoices $review) {}

    public function handle(InvoiceOverdue $event): void
    {
        $active = $this->modules->activeModuleIds($event->organizationId);
        if (! in_array(ReportingServiceProvider::CATALOG_ID, $active, true)
            || ! in_array('afree_billing', $active, true)) {
            return;
        }

        $row = [
            'organization_id' => $event->organizationId,
            'invoice_id' => $event->invoiceId,
            'invoice_number' => $event->invoiceNumber,
            'due_on' => $event->dueDate,
            'observed_balance' => $event->balanceAmount,
            'currency' => $event->currency,
        ];
        DB::table('reporting_overdue_candidates')->insertOrIgnore($row);
        $this->review->review((object) $row);
    }
}
