<?php

declare(strict_types=1);

// Configuration du module : repli temporaire des permissions et préfixes de référence.
return [
    /*
     * Repli de permissions (ADR 0002, décision D3) : tant que le socle n'enregistre pas les codes
     * partners.*, un utilisateur qui possède la permission du module est autorisé. Dès qu'un code
     * existe dans base_permissions, seule l'attribution réelle compte.
     */
    'permissions_fallback' => (bool) env('PARTNERS_PERMISSIONS_FALLBACK', true),

    // Préfixes des références lisibles (CLI-2027-0001, FRN-2027-0001).
    'reference_prefixes' => [
        'customer' => 'CLI',
        'supplier' => 'FRN',
    ],
];
