<?php

declare(strict_types=1);

return [
    'table_prefix' => 'inventory_',
    'permissions_fallback' => false,
    'multi_warehouse_enabled' => true,
    'default_warehouse' => [
        'code' => 'PRINCIPAL',
        'name' => 'Entrepôt principal',
    ],
    'per_page' => 25,
    /*
     * Codes d'unités de Catalogue considérées comme discrètes (entiers uniquement).
     * Les unités mesurables (kg, g, l, ml, m, etc.) acceptent jusqu'à 3 décimales.
     */
    'integer_unit_codes' => [
        'PC',
        'PCE',
        'UN',
        'UNIT',
        'UNITE',
        'BOX',
        'CAISSE',
        'CARTON',
        'LOT',
        'PAQUET',
        'RAM',
    ],
    'max_decimal_scale' => 3,
];
