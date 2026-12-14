<?php

declare(strict_types=1);

use Afree\Reporting\Contracts\Dto\KpiDto;
use Afree\Reporting\Contracts\Events\KpiReported;

// Exemple fictif : indicateur provenant du module Ventes.
$event = new KpiReported(
    sourceModule: 'afree_sales',
    kpi: new KpiDto(
        key: 'sales_total',
        label: 'Total des ventes',
        value: 250000,
        unit: 'XAF',
        description: 'Montant fictif des ventes pour démonstration',
    ),
);

return $event;