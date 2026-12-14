<?php

declare(strict_types=1);

namespace Afree\Purchase\Tests\Contract;

use Afree\Purchase\Application\Ports\StockReceiver;
use Afree\Purchase\Contracts\Events\GoodsReceived;
use Afree\Purchase\Contracts\Events\PurchaseOrderApproved;
use Afree\Purchase\Contracts\Events\PurchaseOrderCancelled;
use Afree\Purchase\Contracts\Events\PurchaseOrderCreated;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Afree\Purchase\PurchaseServiceProvider;
use Afree\Purchase\Security\PurchaseGate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

final class ManifestAndBoundaryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('p', 32))]);
        $this->app->setLocale('fr');
    }

    public function test_manifest_permissions_routes_services_and_openapi_are_consistent(): void
    {
        $root = dirname(__DIR__, 2);
        $manifest = json_decode((string) file_get_contents($root.'/module.json'), true, 32, JSON_THROW_ON_ERROR);

        $this->assertTrue($this->app->providerIsLoaded(PurchaseServiceProvider::class));
        $this->assertSame('afree_purchase', $manifest['id']);
        $this->assertSame('purchase_', $manifest['table_prefix']);
        $this->assertArrayHasKey('afree_base', $manifest['dependencies']['required']);
        $this->assertArrayHasKey('afree_partners', $manifest['dependencies']['required']);
        $this->assertArrayHasKey('afree_catalog', $manifest['dependencies']['required']);

        $this->assertSame(PurchaseGate::CODES, $manifest['permissions']);
        $this->assertSame(config('purchase.permissions'), $manifest['permissions']);

        foreach ([...$manifest['ui_extensions'], ...$manifest['menus']] as $entry) {
            $this->assertTrue(Route::has($entry['route']), 'Route manquante : '.$entry['route']);
            $this->assertContains($entry['permission'], $manifest['permissions']);
        }

        foreach ($manifest['services'] as $service) {
            $this->assertTrue($this->app->bound($service), 'Service non lié : '.$service);
        }

        $this->assertTrue($this->app->bound(StockReceiver::class));
        foreach ([PurchaseOrderCreated::class, PurchaseOrderApproved::class, GoodsReceived::class, PurchaseOrderCancelled::class] as $event) {
            $this->assertTrue(is_subclass_of($event, ShouldDispatchAfterCommit::class), $event.' doit être publié après commit');
        }
        $this->assertFileExists($root.'/'.$manifest['openapi']);
    }

    public function test_purchase_permissions_command_registers_all_permissions_idempotently(): void
    {
        $this->artisan('purchase:permissions')->assertSuccessful();
        $this->artisan('purchase:permissions')->assertSuccessful();

        $this->assertSame(7, DB::table('base_permissions')->where('code', 'like', 'purchase.%')->count());
        $this->assertSame(0, DB::table('base_role_permissions')->count());
    }

    public function test_purchase_module_respects_inter_module_boundaries_and_controller_rules(): void
    {
        $srcDir = dirname(__DIR__, 2).'/src';
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($srcDir));

        foreach ($iterator as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $path = str_replace('\\', '/', $file->getPathname());
            $content = (string) file_get_contents($file->getPathname());

            // 1. Aucune requête SQL ou référence directe à des tables d'autres modules métier.
            $this->assertDoesNotMatchRegularExpression(
                '/\b(catalog_|partners_|inventory_|sales_|crm_|billing_|hr_)[a-z0-9_]+/i',
                $content,
                'Référence directe à une table étrangère interdite dans '.$path
            );

            // 2. Frontière Deptrac : les imports vers d'autres modules métier passent uniquement par Contracts.
            preg_match_all('/^\s*use\s+Afree\\\\([A-Z][A-Za-z0-9]*)\\\\([^;]+);/m', $content, $matches, PREG_SET_ORDER);
            foreach ($matches as $match) {
                $moduleNs = $match[1];
                $subNs = $match[2];
                if (in_array($moduleNs, ['Base', 'Purchase'], true)) {
                    continue;
                }
                $this->assertTrue(
                    str_starts_with($subNs, 'Contracts\\'),
                    "Dépendance interdite hors contrat vers Afree\\{$moduleNs}\\{$subNs} dans {$path}"
                );
            }

            // 3. Aucune vérification de rôle codée en dur ni logique de requête DB directe dans les contrôleurs.
            if (str_contains($path, '/Http/Controllers/')) {
                $this->assertDoesNotMatchRegularExpression(
                    '/\bhasRole\s*\(|DB::table\s*\(|DB::transaction\s*\(/',
                    $content,
                    'Logique métier ou vérification de rôle interdite dans le contrôleur '.$path
                );
            }
        }
    }
}
