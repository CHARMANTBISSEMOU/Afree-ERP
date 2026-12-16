<?php

declare(strict_types=1);

// Dictionnaire français des libellés et messages utilisés par les vues et contrôleurs du module.
return [
    'module' => 'Partenaires',
    'home' => 'Vue d’ensemble',
    'create' => [
        'customer' => 'Ajouter un client',
        'supplier' => 'Ajouter un fournisseur',
        'submit' => 'Enregistrer la fiche',
    ],
    'edit' => ['title' => 'Modifier :name', 'submit' => 'Enregistrer les modifications'],
    'cancel' => 'Annuler',
    'fields' => [
        'reference' => 'Référence',
        'kind' => 'Type de tiers',
        'name' => 'Raison sociale ou nom',
        'trade_name' => 'Nom commercial',
        'roles' => 'Rôles',
        'is_customer' => 'Client',
        'is_supplier' => 'Fournisseur',
        'tax_id' => 'Identifiant fiscal (NIU)',
        'email' => 'Adresse e-mail',
        'phone' => 'Téléphone',
        'website' => 'Site web',
        'sales_rep_user_id' => 'Responsable commercial',
        'notes' => 'Notes internes',
        'status' => 'État',
        'archived_at' => 'Archivée le',
        'created_at' => 'Créée le',
    ],
    'kind' => ['company' => 'Entreprise', 'individual' => 'Particulier'],
    'status' => ['active' => 'Active', 'archived' => 'Archivée'],
    'role' => ['customer' => 'Client', 'supplier' => 'Fournisseur'],
    'not_provided' => 'Non renseigné',
    'show' => [
        'start_quote' => 'Créer un devis',
        'eyebrow' => 'Fiche partenaire',
        'identity' => 'Identité',
        'contact' => 'Coordonnées',
        'edit' => 'Modifier',
        'archive' => 'Archiver',
        'reactivate' => 'Réactiver',
        'archive_confirm' => 'Archiver cette fiche ? Elle restera consultable mais ne pourra plus être utilisée sur un nouveau document.',
        'archived_notice' => 'Cette fiche est archivée depuis le :date. Elle reste consultable.',
    ],
    'tabs' => [
        'summary' => 'Résumé',
        'contacts' => 'Contacts',
        'addresses' => 'Adresses',
        'coming_soon' => 'Cet onglet sera disponible prochainement.',
    ],
    'flash' => [
        'created' => 'Fiche :reference créée.',
        'updated' => 'Fiche :reference mise à jour.',
        'archived' => 'Fiche :reference archivée.',
        'reactivated' => 'Fiche :reference réactivée.',
    ],
    'errors' => [
        'duplicate_tax_id' => 'Un partenaire de votre entreprise utilise déjà cet identifiant fiscal.',
        'role_required' => 'Cochez au moins un rôle : client ou fournisseur.',
        'archived' => 'Cette fiche est archivée : réactivez-la avant de la modifier.',
    ],
];
