<?php

declare(strict_types=1);

return [
    'title' => 'Historique commercial',
    'latest' => 'Les 10 dernières opérations de chaque catégorie.',
    'sections' => ['sales_orders' => 'Commandes de ce client', 'invoices' => 'Factures de ce client', 'purchase_orders' => 'Commandes à ce fournisseur'],
    'fields' => ['reference' => 'Référence', 'date' => 'Date', 'status' => 'Statut', 'total' => 'Total TTC'],
    'empty' => 'Aucune opération enregistrée.',
    'unavailable' => 'Historique indisponible. Vérifiez l’activation du module et vos droits de consultation.',
    'unnumbered' => 'Facture sans numéro',
    'other_status' => 'Voir le détail',
    'statuses' => [
        'draft' => 'Brouillon', 'validated' => 'Validée', 'partially_delivered' => 'Livrée en partie', 'delivered' => 'Livrée',
        'submitted' => 'Soumise', 'pending_approval' => 'En attente d’approbation', 'open' => 'Ouverte',
        'partially_received' => 'Reçue en partie', 'received' => 'Reçue', 'cancelled' => 'Annulée',
        'issued' => 'Émise', 'paid' => 'Payée', 'partially_paid' => 'Payée en partie', 'overdue' => 'En retard', 'credited' => 'Créditée',
    ],
];
