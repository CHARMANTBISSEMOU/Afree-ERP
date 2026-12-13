<?php

declare(strict_types=1);

return [
    'module_name' => 'Stocks',
    'nav' => [
        'stock' => 'Niveaux de stock',
        'reservations' => 'Réservations',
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
    'reservations' => [
        'title' => 'Réservations',
        'subtitle' => 'Réserver rend une quantité indisponible sans la sortir physiquement. Une expédition confirmée crée une sortie de stock.',
        'create' => 'Créer une réservation',
        'history' => 'Historique des réservations',
        'reserve' => 'Réserver',
        'release' => 'Libérer',
        'commit' => 'Confirmer l’expédition',
        'reserved' => 'Réservée',
        'released' => 'Libérée',
        'committed' => 'Expédiée',
        'empty' => 'Aucune réservation à afficher.',
    ],
];
