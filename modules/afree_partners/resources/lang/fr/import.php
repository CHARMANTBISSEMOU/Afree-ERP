<?php

declare(strict_types=1);

// Textes du fichier d'erreurs de l'import CSV (M2-D).
return [
    'columns' => ['line' => 'Ligne', 'name' => 'Nom', 'status' => 'Résultat', 'reason' => 'Motif'],
    'status' => ['created' => 'Créée', 'skipped' => 'Mise de côté', 'failed' => 'Refusée'],
    'fields' => [
        'row' => 'Ligne', 'name' => 'Nom', 'kind' => 'Type', 'is_customer' => 'Client', 'is_supplier' => 'Fournisseur',
        'roles' => 'Rôles', 'trade_name' => 'Nom commercial', 'tax_id' => 'Identifiant fiscal', 'email' => 'E-mail',
        'phone' => 'Téléphone', 'website' => 'Site web', 'notes' => 'Notes',
    ],
    'errors' => [
        'required' => 'obligatoire',
        'too_long' => 'trop long',
        'invalid' => 'valeur invalide',
        'invalid_boolean' => 'répondre oui ou non',
        'column_count' => 'le nombre de colonnes ne correspond pas à l’en-tête',
        'duplicate_tax_id' => 'identifiant fiscal déjà utilisé',
        'possible_duplicate' => 'ressemble à la fiche :context (doublon possible)',
        'forbidden' => 'vous ne pouvez pas créer ce rôle (:context)',
        'roles' => ['required' => 'au moins un rôle (client ou fournisseur) est obligatoire'],
    ],
];
