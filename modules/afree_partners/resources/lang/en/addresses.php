<?php

declare(strict_types=1);

// English dictionary for partner addresses labels and messages (task B3).
return [
    'empty' => 'No address recorded for this partner yet.',
    'default_badge' => 'Default',
    'add_title' => 'Add an address',
    'edit_action' => 'Edit',
    'save_action' => 'Save',
    'add_action' => 'Add address',
    'delete_action' => 'Remove',
    'delete_confirm' => 'Remove this address from the partner record?',
    'types' => [
        'billing' => 'Billing',
        'shipping' => 'Shipping',
    ],
    'fields' => [
        'type' => 'Address type',
        'line1' => 'Address line 1',
        'line2' => 'Address line 2',
        'city' => 'City',
        'region' => 'Region / State',
        'postal_code' => 'Postal code',
        'country' => 'Country code (2-letter ISO)',
        'is_default' => 'Default address for this type',
    ],
    'placeholders' => [
        'line1' => 'e.g. 12 School Street',
        'line2' => 'e.g. Building B',
        'city' => 'e.g. Douala',
        'region' => 'e.g. Littoral',
        'postal_code' => 'e.g. PO Box 1234',
        'country' => 'CM',
    ],
    'flash' => [
        'created' => 'Address added to the record.',
        'updated' => 'Address updated.',
        'deleted' => 'Address removed from the record.',
    ],
];
