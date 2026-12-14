<?php

declare(strict_types=1);

return [
    'table_prefix' => 'billing_',

    'default_currency' => 'XAF',

    // Échéance par défaut (jours après l'émission) quand la facture n'en a pas.
    'default_due_days' => 30,

    // Convention monétaire par devise : précision en unités mineures et symbole d'affichage.
    'currencies' => [
        'XAF' => ['precision' => 0, 'symbol' => 'FCFA', 'label' => 'Franc CFA (XAF)'],
        'XOF' => ['precision' => 0, 'symbol' => 'FCFA', 'label' => 'Franc CFA (XOF)'],
        'EUR' => ['precision' => 2, 'symbol' => '€', 'label' => 'Euro (EUR)'],
        'USD' => ['precision' => 2, 'symbol' => '$', 'label' => 'Dollar US (USD)'],
    ],

    // Repli local tant que `php artisan billing:permissions` n'a pas déclaré les codes dans base_permissions.
    'permissions_fallback' => true,

    // Moyens d'encaissement manuels uniquement (aucune passerelle ni connexion bancaire en v1).
    'default_payment_methods' => [
        [
            'code' => 'cash',
            'label' => 'Espèces',
            'requires_reference' => false,
            'sort_order' => 10,
        ],
        [
            'code' => 'bank_transfer',
            'label' => 'Virement bancaire',
            'requires_reference' => true,
            'sort_order' => 20,
        ],
        [
            'code' => 'check',
            'label' => 'Chèque',
            'requires_reference' => true,
            'sort_order' => 30,
        ],
        [
            'code' => 'mobile_money',
            'label' => 'Mobile Money',
            'requires_reference' => true,
            'sort_order' => 40,
        ],
    ],
];
