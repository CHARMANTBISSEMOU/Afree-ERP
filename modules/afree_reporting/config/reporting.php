<?php

declare(strict_types=1);

return [
    /*
     * Repli de permissions : tant qu'un code reporting.* n'est pas encore enregistré dans base_permissions
     * par le socle ou le lot C, l'accès au module Pilotage autorise l'opération.
     * Dès qu'un code existe en base, seule son attribution réelle à un rôle compte.
     */
    'permissions_fallback' => (bool) env('REPORTING_PERMISSIONS_FALLBACK', false),

    /*
     * IDs acceptés dans base_module_installations en attendant la confirmation définitive
     * du Groupe 1 entre afree_reporting et afree_reports (utilisé par demo-catalog).
     */
    'module_ids' => ['afree_reporting', 'afree_reports'],

    // Devise et fuseau par défaut pour les rapports lorsque l'organisation ne fournit pas d'autre valeur.
    'default_currency' => env('REPORTING_DEFAULT_CURRENCY', 'FCFA'),
    'default_timezone' => env('REPORTING_DEFAULT_TIMEZONE', 'Africa/Douala'),

    /*
     * Mode de source de données :
     * - 'facts' et 'auto' : données réelles uniquement, indisponibles en l'absence de projection.
     * - 'demo' : données fictives explicites, uniquement en local ou en test.
     */
    'data_mode' => env('REPORTING_DATA_MODE', 'facts'),
];
