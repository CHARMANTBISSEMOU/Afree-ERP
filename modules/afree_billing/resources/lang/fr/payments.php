<?php

declare(strict_types=1);

return [
    'title' => 'Paiements clients',
    'recorded' => 'Le paiement a bien été enregistré.',
    'replayed' => 'Demande déjà traitée : le paiement existant a été restitué sans doublon.',
    'allocated' => 'L’imputation a bien été enregistrée.',
    'methods' => [
        'cash' => 'Espèces',
        'bank_transfer' => 'Virement bancaire',
        'check' => 'Chèque',
        'mobile_money' => 'Mobile Money',
    ],
    'statuses' => [
        'draft' => 'Brouillon',
        'issued' => 'Émise',
        'partially_paid' => 'Partiellement payée',
        'partially_credited' => 'Partiellement compensée par un avoir',
        'settled' => 'Réglée par paiement et avoir',
        'credited' => 'Entièrement compensée par un avoir',
        'paid' => 'Payée',
        'cancelled' => 'Annulée',
    ],
    'export' => [
        'payments_label' => 'Exporter CSV',
        'receivables_label' => 'Exporter CSV',
    ],
];
