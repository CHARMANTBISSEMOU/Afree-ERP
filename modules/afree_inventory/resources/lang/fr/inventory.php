<?php

declare(strict_types=1);

return [
    'module_name' => 'Stocks',
    'nav' => [
        'stock' => 'Niveaux de stock',
        'warehouses' => 'Entrepôts',
    ],
    'stock' => [
        'title' => 'Niveaux de stock',
        'subtitle' => 'Consultez les quantités physiques, réservées, disponibles et attendues par article et entrepôt.',
        'not_provided' => 'non renseignée',
        'low_stock' => 'Stock bas',
        'ok_stock' => 'Normal',
        'threshold_updated' => 'Seuil d’alerte enregistré.',
    ],
    'warehouses' => [
        'title' => 'Entrepôts',
        'subtitle' => 'Décrivez les lieux de stockage, leur statut et les règles de sélection.',
        'created' => 'Entrepôt créé.',
        'updated' => 'Entrepôt mis à jour.',
        'default_updated' => 'Entrepôt par défaut mis à jour.',
        'status_active' => 'Actif',
        'status_inactive' => 'Inactif',
    ],
    'adjustments' => [
        'title' => 'Inventaires',
        'subtitle' => 'Saisissez le comptage physique, consultez les écarts et faites valider par un compte habilité.',
        'created' => 'Inventaire :reference ouvert.',
        'line_saved' => 'Comptage enregistré.',
        'cancelled' => 'Inventaire annulé.',
    ],
];
