<?php

declare(strict_types=1);

return [
    'common' => [
        'home' => 'Vue d’ensemble',
        'module' => 'Pilotage',
        'reports' => 'Rapports',
        'not_provided' => 'Non renseigné',
        'open' => 'Ouvrir le rapport →',
        'apply_filters' => 'Appliquer les filtres',
        'export_csv' => 'Exporter en CSV',
        'export_pdf' => 'Exporter en PDF',
        'no_runs' => 'Aucune exécution enregistrée pour cette organisation.',
        'recent_runs' => 'Exécutions récentes',
    ],
    'filters' => [
        'date_from' => 'Date de début',
        'date_to' => 'Date de fin',
        'timezone' => 'Fuseau horaire',
        'period' => 'Période affichée',
        'currency' => 'Devise',
        'last_updated' => 'Dernière mise à jour',
    ],
    'states' => [
        'active' => 'Source active',
        'active_empty' => 'Source active — aucun résultat sur la période (0)',
        'unavailable' => 'Données indisponibles',
        'delayed' => 'Flux en retard (vérifier la dernière mise à jour)',
    ],
    'export' => [
        'report' => 'Rapport',
        'period' => 'Période',
        'currency' => 'Devise',
        'source_status' => 'État de la source',
        'last_updated' => 'Dernière mise à jour',
    ],
    'summary' => [
        'orders_count' => 'Nombre de commandes',
        'total_amount' => 'Total des ventes',
        'invoiced_total' => 'Total facturé',
        'paid_total' => 'Total encaissé',
        'remaining_total' => 'Reste à payer',
    ],
    'reports' => [
        'index_title' => 'Rapports et exports',
        'index_description' => 'Consultez les rapports prédéfinis de l’entreprise et exportez-les avec les mêmes filtres et droits.',
        'sales' => [
            'title' => 'Rapport de ventes',
            'description' => 'Commandes validées sur la période filtrée, hors brouillons et paiements.',
            'columns' => [
                'date' => 'Date',
                'reference' => 'Référence commande',
                'customer' => 'Client',
                'status' => 'Statut',
                'amount' => 'Montant',
            ],
        ],
        'invoices_payments' => [
            'title' => 'Suivi des factures et paiements',
            'description' => 'Distinction entre montants facturés, montants encaissés et reste à payer après avoirs ou annulations.',
            'columns' => [
                'date' => 'Date d’émission',
                'invoice' => 'Facture',
                'customer' => 'Client',
                'invoiced' => 'Facturé',
                'paid' => 'Encaissé',
                'remaining' => 'Reste à payer',
                'status' => 'Statut',
            ],
        ],
    ],
    'errors' => [
        'invalid_currency' => 'La devise indiquée n’est pas prise en charge.',
        'unknown_report' => 'Le rapport demandé est inconnu.',
        'invalid_timezone' => 'Le fuseau horaire indiqué est invalide.',
        'invalid_date' => 'Le format de date doit être AAAA-MM-JJ.',
        'invalid_period' => 'La date de fin doit être postérieure ou égale à la date de début.',
        'invalid_format' => 'Le format d’export doit être csv ou pdf.',
    ],
];
