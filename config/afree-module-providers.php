<?php

// Temporary, explicitly enabled bridge until Group 2 delivers module.json.
// Production discovers only modules with a manifest in the reviewed checkout.
return [
    'partners_pilot' => env('AFREE_ENABLE_PARTNERS_PILOT', false),
];
