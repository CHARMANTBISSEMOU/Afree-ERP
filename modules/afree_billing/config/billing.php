<?php

declare(strict_types=1);

return [
    'table_prefix' => 'billing_',
    'default_currency' => 'XAF',
    'default_due_days' => 30,
    'currencies' => [
        'XAF' => ['precision' => 0, 'symbol' => 'FCFA', 'label' => 'Franc CFA (XAF)'],
        'XOF' => ['precision' => 0, 'symbol' => 'FCFA', 'label' => 'Franc CFA (XOF)'],
        'EUR' => ['precision' => 2, 'symbol' => '€', 'label' => 'Euro (EUR)'],
        'USD' => ['precision' => 2, 'symbol' => '$', 'label' => 'Dollar US (USD)'],
    ],
    'permissions_fallback' => true,
    'default_payment_methods' => [
        ['code' => 'cash', 'label' => 'Espèces', 'requires_reference' => false, 'sort_order' => 10],
        ['code' => 'bank_transfer', 'label' => 'Virement bancaire', 'requires_reference' => true, 'sort_order' => 20],
        ['code' => 'check', 'label' => 'Chèque', 'requires_reference' => true, 'sort_order' => 30],
        ['code' => 'mobile_money', 'label' => 'Mobile Money', 'requires_reference' => true, 'sort_order' => 40],
    ],
];
