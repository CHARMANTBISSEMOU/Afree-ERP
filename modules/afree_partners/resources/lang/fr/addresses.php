<?php

declare(strict_types=1);

// Dictionnaire français des libellés et messages pour les adresses d'un partenaire (tâche B3).
return [
    'empty' => 'Aucune adresse enregistrée pour ce partenaire.',
    'default_badge' => 'Par défaut',
    'add_title' => 'Ajouter une adresse',
    'edit_action' => 'Modifier',
    'save_action' => 'Enregistrer',
    'add_action' => 'Ajouter l’adresse',
    'delete_action' => 'Retirer',
    'delete_confirm' => 'Retirer cette adresse de la fiche partenaire ?',
    'types' => [
        'billing' => 'Facturation',
        'shipping' => 'Livraison',
    ],
    'fields' => [
        'type' => 'Type d’adresse',
        'line1' => 'Adresse (ligne 1)',
        'line2' => 'Complément (ligne 2)',
        'city' => 'Ville',
        'region' => 'Région / État',
        'postal_code' => 'Code postal / BP',
        'country' => 'Code pays (ISO 2 lettres)',
        'is_default' => 'Adresse par défaut pour ce type',
    ],
    'placeholders' => [
        'line1' => 'Ex. 12 rue des Écoles',
        'line2' => 'Ex. Quartier Bonapriso',
        'city' => 'Ex. Douala',
        'region' => 'Ex. Littoral',
        'postal_code' => 'Ex. BP 1234',
        'country' => 'CM',
    ],
    'flash' => [
        'created' => 'Adresse ajoutée à la fiche.',
        'updated' => 'Adresse mise à jour.',
        'deleted' => 'Adresse retirée de la fiche.',
    ],
];
