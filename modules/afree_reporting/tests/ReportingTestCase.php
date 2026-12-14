<?php

declare(strict_types=1);

namespace Afree\Reporting\Tests;

use Afree\Reporting\ReportingServiceProvider;
use Composer\Autoload\ClassLoader;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\RegisterProviders;
use Tests\TestCase;

(static function (): void {
    static $registered = false;
    if ($registered) {
        return;
    }

    $loader = new ClassLoader;
    $loader->addPsr4('Afree\\Reporting\\', dirname(__DIR__).'/src');
    $loader->addPsr4('Afree\\Reporting\\Tests\\', __DIR__);
    $loader->register();
    $registered = true;
})();

/**
 * Classe de base des tests du module Pilotage.
 * Enregistre ReportingServiceProvider avant le chargement des routes du socle
 * tant que module.json (Lot C) n'est pas encore fusionné dans la branche.
 */
abstract class ReportingTestCase extends TestCase
{
    public function createApplication(): Application
    {
        /** @var Application $app */
        $app = require dirname(__DIR__, 3).'/bootstrap/app.php';
        $app->afterBootstrapping(RegisterProviders::class, static function () use ($app): void {
            $app->register(ReportingServiceProvider::class);
        });
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }
}
