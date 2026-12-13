<?php

declare(strict_types=1);

return [
    'module_name' => 'Inventory',
    'nav' => [
        'stock' => 'Stock levels',
        'reservations' => 'Reservations',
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
    'reservations' => [
        'title' => 'Reservations',
        'subtitle' => 'Reserving makes a quantity unavailable without physically issuing it. A confirmed shipment records a stock issue.',
        'create' => 'Create a reservation',
        'history' => 'Reservation history',
        'reserve' => 'Reserve',
        'release' => 'Release',
        'commit' => 'Confirm shipment',
        'reserved' => 'Reserved',
        'released' => 'Released',
        'committed' => 'Shipped',
        'empty' => 'No reservations to display.',
    ],
];
