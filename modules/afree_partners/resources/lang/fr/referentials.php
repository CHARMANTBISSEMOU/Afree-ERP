<?php

declare(strict_types=1);

// Dictionnaire français des réglages partenaires : catégories et conditions de paiement (tâche B4).
return [
    'title' => 'Réglages des partenaires',
    'eyebrow' => 'Référentiels du module Partenaires',
    'subtitle' => 'Définissez les catégories de tiers et les conditions de paiement utilisées sur vos fiches et documents.',
    'categories_title' => 'Catégories de partenaires',
    'categories_empty' => 'Aucune catégorie enregistrée.',
    'payment_terms_title' => 'Conditions de paiement',
    'payment_terms_empty' => 'Aucune condition de paiement enregistrée.',
    'add_category' => 'Ajouter une catégorie',
    'add_payment_term' => 'Ajouter une condition de paiement',
    'save' => 'Enregistrer',
    'edit' => 'Modifier',
    'active' => 'Actif',
    'inactive' => 'Inactif',
    'none' => 'Aucune',
    'days_unit' => ':days j',
    'fields' => [
        'category' => 'Catégorie',
        'category_name' => 'Nom de la catégorie',
        'payment_term' => 'Condition de paiement',
        'code' => 'Code',
        'label' => 'Libellé',
        'days' => 'Délai (jours)',
        'is_active' => 'Actif',
    ],
    'placeholders' => [
        'category_name' => 'Ex. Écoles, Grossistes',
        'code' => 'Ex. NET45',
        'label' => 'Ex. 45 jours fin de mois',
    ],
    'flash' => [
        'category_created' => 'Catégorie ajoutée.',
        'category_updated' => 'Catégorie mise à jour.',
        'payment_term_created' => 'Condition de paiement ajoutée.',
        'payment_term_updated' => 'Condition de paiement mise à jour.',
    ],
    'errors' => [
        'duplicate_category' => 'Une catégorie porte déjà ce nom dans votre entreprise.',
        'duplicate_payment_term' => 'Une condition de paiement utilise déjà ce code dans votre entreprise.',
        'invalid_payment_days' => 'Le délai en jours doit être supérieur ou égal à zéro.',
    ],
];
