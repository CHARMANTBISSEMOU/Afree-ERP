<?php

declare(strict_types=1);

// Bootstrap local au module afree_sales : charge l'autoload du projet,
// puis les classes Afree\Sales\ depuis src/. Ne modifie aucun fichier partagé.
require_once dirname(__DIR__, 3).'/vendor/autoload.php';

spl_autoload_register(static function (string $class): void {
    $prefix = 'Afree\\Sales\\';
    if (! str_starts_with($class, $prefix)) {
        return;
    }
    $relative = substr($class, strlen($prefix));
    $file = dirname(__DIR__).'/src/'.str_replace('\\', '/', $relative).'.php';
    if (is_file($file)) {
        require_once $file;
    }
});
