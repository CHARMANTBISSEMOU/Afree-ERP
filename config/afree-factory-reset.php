<?php

return [
    // Enable only on a PostgreSQL namespace dedicated to this local installation.
    'enabled' => (bool) env('AFREE_FACTORY_RESET_ENABLED', false),
    'database' => env('AFREE_FACTORY_RESET_DATABASE'),
    'schema' => env('AFREE_FACTORY_RESET_SCHEMA'),
];
