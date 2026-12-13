<?php

declare(strict_types=1);

return [
    'module_name' => 'Facturation',
    'payments' => [
        'title' => 'Paiements clients',
        'subtitle' => 'Enregistrez manuellement les règlements reçus, imputez-les sur une ou plusieurs factures et suivez le reste à affecter.',
        'new' => 'Enregistrer un paiement',
        'manual_notice' => 'Enregistrement manuel uniquement : sélectionnez le moyen déjà utilisé par le client (espèces, virement, chèque ou Mobile Money). Aucun prélèvement ni passerelle externe n’est exécuté.',
        'methods' => [
            'cash' => 'Espèces',
            'bank_transfer' => 'Virement bancaire',
            'check' => 'Chèque',
            'mobile_money' => 'Mobile Money',
        ],
        'recorded_success' => 'Le paiement de :amount a bien été enregistré.',
        'replayed_notice' => 'Demande déjà traitée : le paiement existant a été restitué sans doublon.',
        'allocated_success' => 'L’imputation de :amount a bien été enregistrée.',
    ],
    'receivables' => [
        'title' => 'Impayés & échéances',
        'subtitle' => 'Surveillez les soldes ouverts par client, identifiez les factures échues et encaissez directement le reste dû.',
        'detect_overdue' => 'Vérifier les retards',
        'detected_notice' => ':count nouvelle(s) alerte(s) de facture en retard publiée(s).',
    ],
    'statuses' => [
        'draft' => 'Brouillon',
        'issued' => 'Émise',
        'partially_paid' => 'Partiellement payée',
        'paid' => 'Payée',
        'cancelled' => 'Annulée',
    ],
    'errors' => [
        'duplicate_payment' => 'Un paiement avec cette clé d’idempotence a déjà été enregistré.',
        'overpayment_payment' => 'La somme imputée dépasse le montant disponible du paiement.',
        'overpayment_invoice' => 'Le montant imputé dépasse le solde restant dû de la facture :invoice.',
        'invoice_not_payable' => 'La facture :invoice ne peut pas recevoir de paiement (état : :status).',
        'currency_mismatch' => 'La devise de la facture (:invoice_currency) ne correspond pas à celle du paiement (:payment_currency).',
        'customer_mismatch' => 'La facture :invoice n’appartient pas au client sélectionné.',
        'invalid_payment' => 'Les données du paiement sont invalides.',
    ],
];
