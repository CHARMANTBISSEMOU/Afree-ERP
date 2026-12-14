<?php

declare(strict_types=1);

return [
    // Repli de développement : le droit d’accès au module s’applique tant qu’un droit crm.*
    // n’a pas encore été créé. Dès qu’il est enregistré, son attribution explicite est requise.
    // Named transports and verified sender identities approved by deployment, per organization.
    'email_profiles' => [],

    'permissions_fallback' => env('AFREE_CRM_PERMISSIONS_FALLBACK', true),
];
