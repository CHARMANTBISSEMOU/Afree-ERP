<?php

declare(strict_types=1);

// English dictionary for partner settings: categories and payment terms (task B4).
return [
    'title' => 'Partner settings',
    'eyebrow' => 'Partners module referentials',
    'subtitle' => 'Manage partner categories and payment terms used across records and documents.',
    'categories_title' => 'Partner categories',
    'categories_empty' => 'No category recorded yet.',
    'payment_terms_title' => 'Payment terms',
    'payment_terms_empty' => 'No payment term recorded yet.',
    'add_category' => 'Add category',
    'add_payment_term' => 'Add payment term',
    'save' => 'Save',
    'edit' => 'Edit',
    'active' => 'Active',
    'inactive' => 'Inactive',
    'none' => 'None',
    'days_unit' => ':days d',
    'fields' => [
        'category' => 'Category',
        'category_name' => 'Category name',
        'payment_term' => 'Payment term',
        'code' => 'Code',
        'label' => 'Label',
        'days' => 'Days',
        'is_active' => 'Active',
    ],
    'placeholders' => [
        'category_name' => 'e.g. Schools, Wholesalers',
        'code' => 'e.g. NET45',
        'label' => 'e.g. 45 days net',
    ],
    'flash' => [
        'category_created' => 'Category added.',
        'category_updated' => 'Category updated.',
        'payment_term_created' => 'Payment term added.',
        'payment_term_updated' => 'Payment term updated.',
    ],
    'errors' => [
        'duplicate_category' => 'A category with this name already exists in your company.',
        'duplicate_payment_term' => 'A payment term with this code already exists in your company.',
        'invalid_payment_days' => 'Days must be zero or greater.',
    ],
];
