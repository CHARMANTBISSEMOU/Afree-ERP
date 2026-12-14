<?php

declare(strict_types=1);

// Bootstrap local au module afree_sales : charge l'autoload du projet,
// puis les classes Afree\Sales\ depuis src/. Ne modifie aucun fichier partagé.
require_once dirname(__DIR__, 3).'/vendor/autoload.php';

// Afree\Sales\ : notre module. Afree\Partners\ : contrats publics des modules Partenaires et Catalogue (lecture seule).
spl_autoload_register(static function (string $class): void {
    // Le préfixe le plus précis (Tests) doit venir avant Afree\Sales\.
    $maps = [
        'Afree\\Sales\\Tests\\' => __DIR__.'/',
        'Afree\\Sales\\' => dirname(__DIR__).'/src/',
        'Afree\\Partners\\' => dirname(__DIR__, 2).'/afree_partners/src/',
        'Afree\\Catalog\\' => dirname(__DIR__, 2).'/afree_catalog/src/',
    ];
    foreach ($maps as $prefix => $dir) {
        if (! str_starts_with($class, $prefix)) {
            continue;
        }
        $file = $dir.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';
        if (is_file($file)) {
            require_once $file;
        }

        return;
    }
});
