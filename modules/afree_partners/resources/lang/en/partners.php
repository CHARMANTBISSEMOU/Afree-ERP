<?php

declare(strict_types=1);

// English dictionary for the labels and messages used by this module's views and controllers.
return [
    'module' => 'Partners',
    'home' => 'Overview',
    'create' => [
        'customer' => 'Add a customer',
        'supplier' => 'Add a supplier',
        'submit' => 'Save record',
    ],
    'edit' => ['title' => 'Edit :name', 'submit' => 'Save changes'],
    'cancel' => 'Cancel',
    'fields' => [
        'reference' => 'Reference',
        'kind' => 'Party type',
        'name' => 'Legal name or full name',
        'trade_name' => 'Trade name',
        'roles' => 'Roles',
        'is_customer' => 'Customer',
        'is_supplier' => 'Supplier',
        'tax_id' => 'Tax identifier',
        'email' => 'Email address',
        'phone' => 'Phone',
        'website' => 'Website',
        'sales_rep_user_id' => 'Sales representative',
        'notes' => 'Internal notes',
        'status' => 'Status',
        'archived_at' => 'Archived on',
        'created_at' => 'Created on',
    ],
    'kind' => ['company' => 'Company', 'individual' => 'Individual'],
    'status' => ['active' => 'Active', 'archived' => 'Archived'],
    'role' => ['customer' => 'Customer', 'supplier' => 'Supplier'],
    'not_provided' => 'Not provided',
    'show' => [
        'start_quote' => 'Create a quote',
        'eyebrow' => 'Partner record',
        'identity' => 'Identity',
        'contact' => 'Contact details',
        'edit' => 'Edit',
        'archive' => 'Archive',
        'reactivate' => 'Reactivate',
        'archive_confirm' => 'Archive this record? It stays readable but cannot be used on new documents.',
        'archived_notice' => 'This record has been archived since :date. It stays readable.',
    ],
    'tabs' => [
        'summary' => 'Summary',
        'contacts' => 'Contacts',
        'addresses' => 'Addresses',
        'coming_soon' => 'This tab will be available soon.',
    ],
    'flash' => [
        'created' => 'Record :reference created.',
        'updated' => 'Record :reference updated.',
        'archived' => 'Record :reference archived.',
        'reactivated' => 'Record :reference reactivated.',
    ],
    'errors' => [
        'duplicate_tax_id' => 'Another partner of your company already uses this tax identifier.',
        'role_required' => 'Tick at least one role: customer or supplier.',
        'archived' => 'This record is archived: reactivate it before editing.',
    ],
];
