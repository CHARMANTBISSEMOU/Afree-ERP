<?php

declare(strict_types=1);

namespace Afree\Sales\Tests\Feature;

use Afree\Catalog\Contracts\Services\PriceResolver;
use Afree\Catalog\Contracts\Services\ProductQuery;
use Afree\Catalog\Contracts\Services\TaxRateQuery;
use Afree\Partners\Contracts\Services\CustomerQuery;
use Afree\Sales\Application\Ports\StockReservationGateway;
use Afree\Sales\SalesServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class SkeletonTest extends TestCase
{
    use RefreshDatabase;

    public function test_le_module_est_charge(): void
    {
        $this->assertTrue($this->app->providerIsLoaded(SalesServiceProvider::class));
        $this->assertSame('Ventes', trans('sales::sales.menu', [], 'fr'));
        $this->assertContains('sales.settings.update', config('sales.permissions'));
        $manifest = json_decode(file_get_contents(dirname(__DIR__, 2).'/module.json'), true);
        $this->assertSame(config('sales.permissions'), $manifest['permissions']);
    }

    public function test_les_contrats_voisins_sont_raccordes_et_le_stock_non_simule(): void
    {
        foreach ([CustomerQuery::class, ProductQuery::class, PriceResolver::class, TaxRateQuery::class] as $contract) {
            $this->assertTrue($this->app->bound($contract), $contract);
        }
        $this->assertFalse($this->app->bound(StockReservationGateway::class));
    }

    public function test_la_commande_cree_les_permissions_sans_doublon(): void
    {
        DB::table('base_roles')->insertOrIgnore(['code' => 'admin']);
        $this->artisan('sales:permissions')->assertSuccessful();
        $this->artisan('sales:permissions')->assertSuccessful();

        $this->assertSame(12, DB::table('base_permissions')->where('code', 'like', 'sales.%')->count());
    }
}
