<?php

declare(strict_types=1);

return [
    'table_prefix' => 'purchase_',
    'currency' => 'XAF',
    'per_page' => 25,
    'permissions' => [
        'purchase.order.read',
        'purchase.order.create',
        'purchase.order.submit',
        'purchase.order.approve',
        'purchase.order.cancel',
        'purchase.receipt.create',
        'purchase.approval.manage',
    ],
];
