<?php

return [
    'currency' => 'XAF',
    'quote_validity_days' => 30,

    'permissions' => [
        'sales.quote.read',
        'sales.quote.create',
        'sales.quote.update',
        'sales.quote.send',
        'sales.quote.accept',
        'sales.quote.reject',
        'sales.order.read',
        'sales.order.create',
        'sales.order.validate',
        'sales.order.cancel',
        'sales.delivery.create',
        'sales.settings.update',
    ],

    // PROVISOIRE : actions non couvertes par le cahier, à faire valider par le groupe 1.
    'provisional_actions' => [
        'quote.convert' => 'sales.order.create',
        'order.update' => 'sales.order.create',
        'delivery.read' => 'sales.order.read',
    ],
];
