<?php

declare(strict_types=1);

return [
    'module_name' => 'Inventory',
    'nav' => [
        'stock' => 'Stock levels',
        'warehouses' => 'Warehouses',
    ],
    'stock' => [
        'title' => 'Stock levels',
        'subtitle' => 'View physical, reserved, available, and expected quantities per product and warehouse.',
        'not_provided' => 'not provided',
        'low_stock' => 'Low stock',
        'ok_stock' => 'Normal',
        'threshold_updated' => 'Alert threshold saved.',
    ],
    'warehouses' => [
        'title' => 'Warehouses',
        'subtitle' => 'Describe storage locations, status, and selection rules.',
        'created' => 'Warehouse created.',
        'updated' => 'Warehouse updated.',
        'default_updated' => 'Default warehouse updated.',
        'status_active' => 'Active',
        'status_inactive' => 'Inactive',
    ],
    'adjustments' => [
        'title' => 'Stock counts',
        'subtitle' => 'Enter physical counts, review differences and have them validated by an authorised user.',
        'created' => 'Stock count :reference opened.',
        'line_saved' => 'Count saved.',
        'cancelled' => 'Stock count cancelled.',
    ],
];
