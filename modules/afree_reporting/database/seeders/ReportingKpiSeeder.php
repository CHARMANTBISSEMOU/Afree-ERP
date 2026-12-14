<?php

declare(strict_types=1);

namespace Afree\Reporting\Database\Seeders;

use Illuminate\Database\Seeder;

final class ReportingKpiSeeder extends Seeder
{
    public function run(): void
    {
        // Données fictives de démonstration uniquement.
        $kpis = [
            [
                'key' => 'sales_total',
                'label' => 'Total des ventes',
                'value' => 250000,
                'unit' => 'XAF',
            ],
            [
                'key' => 'invoices_paid',
                'label' => 'Factures payées',
                'value' => 18,
                'unit' => 'factures',
            ],
            [
                'key' => 'stock_alerts',
                'label' => 'Alertes de stock',
                'value' => 4,
                'unit' => 'alertes',
            ],
        ];
    }
}