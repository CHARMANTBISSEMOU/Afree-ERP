<?php

declare(strict_types=1);

namespace Afree\Billing\Console;

use Afree\Billing\Application\Payment\DetectOverdueInvoicesService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class DetectOverdueInvoices extends Command
{
    protected $signature = 'billing:detect-overdue
        {--organization= : Identifiant UUID de l’organisation (sinon toutes les organisations actives)}
        {--as-of= : Date de référence AAAA-MM-JJ (défaut : aujourd’hui)}';

    protected $description = 'Détecte les factures échues impayées et publie les événements InvoiceOverdue dédupliqués.';

    public function handle(DetectOverdueInvoicesService $service): int
    {
        $orgOption = $this->option('organization');
        $asOf = $this->option('as-of');
        $asOfDate = is_string($asOf) && trim($asOf) !== '' ? trim($asOf) : null;

        $organizationIds = is_string($orgOption) && trim($orgOption) !== ''
            ? [trim($orgOption)]
            : DB::table('base_module_installations')
                ->where('module_id', 'afree_billing')
                ->where('state', 'active')
                ->pluck('organization_id')
                ->map(static fn (mixed $id): string => (string) $id)
                ->all();

        $totalEvents = 0;
        foreach ($organizationIds as $organizationId) {
            $events = $service->handle($organizationId, $asOfDate);
            $totalEvents += count($events);
        }

        $this->info($totalEvents.' événement(s) billing.invoice.overdue publié(s).');

        return self::SUCCESS;
    }
}
