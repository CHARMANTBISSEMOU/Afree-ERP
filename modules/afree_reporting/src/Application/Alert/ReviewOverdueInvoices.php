<?php

declare(strict_types=1);

namespace Afree\Reporting\Application\Alert;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Billing\Contracts\Services\InvoiceQuery;
use Afree\Reporting\Application\Report\InvoiceBalances;
use Afree\Reporting\Domain\Alert\OverdueInvoiceRule;
use Afree\Reporting\Domain\Report\ReportCurrency;
use Afree\Reporting\ReportingServiceProvider;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class ReviewOverdueInvoices
{
    public function __construct(
        private readonly ModuleLifecycle $modules,
        private readonly InvoiceBalances $balances,
        private readonly EvaluateOverdueInvoice $evaluate,
        private readonly CloseAlert $close,
    ) {}

    public function handle(): void
    {
        if (app()->bound(InvoiceQuery::class) && Schema::hasTable('reporting_overdue_candidates')) {
            DB::table('reporting_overdue_candidates')->orderBy('id')->chunkById(100, function ($rows): void {
                foreach ($rows as $row) {
                    $this->review($row);
                }
            });
        }
    }

    public function review(object $candidate): void
    {
        $org = (string) $candidate->organization_id;
        $active = $this->modules->activeModuleIds($org);
        if (! in_array(ReportingServiceProvider::CATALOG_ID, $active, true)
            || ! in_array('afree_billing', $active, true) || ! app()->bound(InvoiceQuery::class)) {
            return;
        }
        $id = (string) $candidate->invoice_id;
        $invoice = app(InvoiceQuery::class)->findById($org, $id);
        if ($invoice === null || in_array($invoice->status, ['draft', 'cancelled', 'paid'], true)) {
            $this->close->handle($org, OverdueInvoiceRule::CODE, $id);

            return;
        }

        $current = $this->balances->read($org, $id, $invoice->currency, $invoice->totalAmount);
        $balance = min((int) $candidate->observed_balance, $current['outstanding']);
        if ($balance <= 0) {
            $this->close->handle($org, OverdueInvoiceRule::CODE, $id);

            return;
        }
        $timezone = new DateTimeZone((string) config('reporting.default_timezone', 'Africa/Douala'));
        DB::transaction(function () use ($org, $id, $balance, $invoice, $timezone): void {
            $saved = DB::table('reporting_overdue_candidates')->where('organization_id', $org)
                ->where('invoice_id', $id)->lockForUpdate()->first();
            if ($saved === null || $saved->raised_at !== null) {
                return; // Une alerte clôturée ne se rouvre pas pour le même retard.
            }
            if ($this->evaluate->handle(
                $org, $id, (string) $saved->invoice_number,
                new DateTimeImmutable((string) $saved->due_on, $timezone),
                ReportCurrency::decimal($balance, $invoice->currency),
                new DateTimeImmutable(now($timezone)->format('Y-m-d'), $timezone),
            )) {
                DB::table('reporting_overdue_candidates')->where('id', $saved->id)->update(['raised_at' => now()]);
            }
        });
    }
}
