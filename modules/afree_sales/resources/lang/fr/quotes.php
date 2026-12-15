<?php

return [
    'title' => 'Devis',
    'eyebrow' => 'Ventes',
    'intro' => 'Créez, envoyez et suivez vos devis.',
    'new' => 'Nouveau devis',
    'empty_title' => 'Aucun devis',
    'empty_body' => 'Aucun devis ne correspond à ces critères.',
    'filter' => 'Filtrer',
    'reset' => 'Réinitialiser',
    'all_statuses' => 'Tous les statuts',
    'open' => 'Ouvrir',
    'statuses' => ['draft' => 'Brouillon', 'sent' => 'Envoyé', 'accepted' => 'Accepté', 'refused' => 'Refusé', 'expired' => 'Expiré'],
    'fields' => [
        'number' => 'Numéro', 'customer' => 'Client', 'customer_id' => 'Identifiant du client',
        'customer_choose' => 'Choisir un client',
        'product_choose' => 'Choisir un article',
        'sku_alt' => 'ou saisir le SKU',
        'customer_hint' => 'Identifiant (UUID) du client, visible dans la fiche client.',
        'issued_on' => 'Date du devis', 'valid_until' => 'Valable jusqu\'au', 'status' => 'Statut', 'notes' => 'Notes',
        'from' => 'Du', 'to' => 'Au', 'search_customer' => 'Client (nom ou référence)',
        'sku' => 'Référence article', 'label' => 'Désignation', 'quantity' => 'Quantité', 'unit_price' => 'Prix unitaire HT',
        'discount' => 'Remise %', 'tax' => 'TVA %', 'total_excl' => 'Total HT', 'tax_total' => 'TVA', 'total_incl' => 'Total TTC',
    ],
    'lines_title' => 'Lignes',
    'lines_hint' => 'Saisissez la référence article ; le prix, la TVA et la désignation sont repris du catalogue. Les lignes vides sont ignorées.',
    'actions' => [
        'save' => 'Enregistrer', 'edit' => 'Modifier', 'send' => 'Envoyer au client', 'accept' => 'Marquer accepté',
        'reject' => 'Marquer refusé', 'print' => 'Imprimer / PDF', 'create_order' => 'Créer la commande', 'back' => 'Retour à la liste', 'cancel' => 'Annuler',
        'confirm_accept' => 'Confirmer l\'acceptation de ce devis ?', 'confirm_reject' => 'Confirmer le refus de ce devis ?',
    ],
    'flash' => [
        'created' => 'Devis créé en brouillon.', 'updated' => 'Brouillon enregistré.', 'sent' => 'Devis marqué comme envoyé.',
        'accepted' => 'Devis accepté.', 'refused' => 'Devis refusé.',
    ],
    'errors' => [
        'not_editable' => 'Seul un brouillon peut être modifié.',
        'unknown_sku' => 'Article introuvable ou archivé : :sku.',
        'no_lines' => 'Ajoutez au moins une ligne avec une référence article.',
        'customer' => 'Client introuvable ou archivé.',
    ],
    'print' => ['title' => 'Devis', 'to' => 'Destinataire', 'payment_term' => 'Délai de paiement', 'days' => 'jours', 'print_now' => 'Imprimer ou enregistrer en PDF', 'validity' => 'Valable jusqu\'au'],
];
