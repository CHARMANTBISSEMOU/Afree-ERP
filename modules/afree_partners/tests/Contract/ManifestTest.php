<?php

declare(strict_types=1);

namespace Afree\Partners\Tests\Contract;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Tâche E6 : vérifie que le manifeste ne déclare que des routes, services et ressources existants.
 *
 * Concepts POO : classe de test spécialisée par héritage de `TestCase` ; les méthodes privées regroupent
 * les préparatifs, puis chaque méthode publique expose un scénario indépendant.
 */
final class ManifestTest extends TestCase
{
    /** @return array<string, mixed> */
    private function manifest(): array
    {
        return json_decode((string) file_get_contents(dirname(__DIR__, 2).'/module.json'), true, 32, JSON_THROW_ON_ERROR);
    }

    public function test_declared_screens_use_existing_routes_and_permissions(): void
    {
        $manifest = $this->manifest();

        foreach ([...$manifest['ui_extensions'], ...$manifest['menus']] as $entry) {
            $this->assertTrue(Route::has($entry['route']), $entry['route']);
            $this->assertContains($entry['permission'], $manifest['permissions']);
        }
    }

    public function test_declared_services_are_bound(): void
    {
        foreach ($this->manifest()['services'] as $service) {
            $this->assertTrue($this->app->bound($service), $service);
        }
    }

    public function test_declared_events_and_openapi_file_exist(): void
    {
        $manifest = $this->manifest();
        $names = [];
        foreach (glob(dirname(__DIR__, 2).'/src/Contracts/Events/*.php') ?: [] as $file) {
            if (preg_match("/return '(partners\.[a-z.]+)';/", (string) file_get_contents($file), $found) === 1) {
                $names[] = $found[1];
            }
        }

        $this->assertEqualsCanonicalizing($names, $manifest['events']);
        $this->assertFileExists(dirname(__DIR__, 2).'/'.$manifest['openapi']);
    }
}
