<?php

declare(strict_types=1);

namespace Afree\Catalog\Tests;

use Afree\Catalog\Contracts\Dto\ProductSummary;
use Afree\Catalog\Contracts\Services\{PriceResolver, ProductQuery, TaxRateQuery, UnitQuery};
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class CatalogConsumerContractTest extends TestCase
{
    private const API = '/api/v1/catalog/';

    protected function setUp(): void
    {
        parent::setUp();

        if (config('database.default') === 'pgsql') {
            $this->assertMatchesRegularExpression('/^afree_m03_test_[a-z0-9_]+$/D', (string) DB::connection()->getDatabaseName());
            $schema = 'm03_contracts_'.str_replace('-', '', (string) Str::uuid());
            DB::statement('CREATE SCHEMA '.$schema);
            config(['database.connections.pgsql.search_path' => $schema]);
            DB::purge('pgsql');
        } else {
            $this->assertSame('sqlite', config('database.default'));
            $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        }

        $this->artisan('migrate')->assertSuccessful();
    }

    private function firstWorkspace(): string
    {
        $this->get('/connexion')->assertRedirect('/premier-demarrage');
        $password = 'Mot-de-passe-fictif-contrats-2026';
        $this->post('/premier-demarrage', [
            'workspace' => 'recette',
            'name' => 'Admin recette Catalogue',
            'email' => 'catalogue@example.test',
            'password' => $password,
            'password_confirmation' => $password,
        ])->assertRedirect('/accueil')->assertSessionHasNoErrors();

        return (string) DB::table('base_organizations')->value('id');
    }

    private function install(): void
    {
        $this->get('/modules/afree_catalog')->assertOk();
        $this->post('/modules/afree_catalog/installer')
            ->assertRedirect('/modules/afree_catalog/prete')->assertSessionHasNoErrors();
        $this->get('/modules/afree_catalog/prete')->assertOk();
    }

    private function grantCatalogPermissions(): void
    {
        $this->artisan('catalog:permissions', ['--role' => 'admin', '--grant' => [
            'catalog.product.read', 'catalog.product.create', 'catalog.product.archive',
            'catalog.unit.manage', 'catalog.taxrate.manage', 'catalog.price.update',
        ]])->assertSuccessful();
    }

    private function create(string $resource, array $data): string
    {
        return $this->postJson(self::API.$resource, $data)->assertCreated()->json('id');
    }

    private function createProduct(string $unitId, array $attributes = []): string
    {
        return $this->create('products', $attributes + [
            'name' => 'Cahier fictif',
            'sku' => 'CA-RECETTE',
            'type' => 'stockable',
            'unit_id' => $unitId,
            'standard_price' => '1000',
            'currency' => 'XAF',
        ]);
    }

    public function test_stocks_reads_article_type_unit_and_archive_through_contracts(): void
    {
        $organization = $this->firstWorkspace();
        $this->get(route('catalog.products.index'))->assertNotFound();
        $this->install();
        $this->assertDatabaseHas('base_module_installations', [
            'organization_id' => $organization, 'module_id' => 'afree_catalog', 'state' => 'active',
        ]);
        $this->assertDatabaseCount('base_module_installations', 1);
        $this->get(route('catalog.products.index'))->assertForbidden();
        $this->get(route('catalog.products.create'))->assertForbidden();
        $this->grantCatalogPermissions();
        $this->get(route('catalog.products.index'))->assertOk();
        $this->get(route('catalog.services.index'))->assertOk();

        $unit = $this->create('units', ['name' => 'Pièce', 'code' => 'PC']);
        $product = $this->createProduct($unit, ['barcode' => '000123']);
        $service = $this->createProduct($unit, ['type' => 'service', 'sku' => 'REL-RECETTE']);

        $products = app(ProductQuery::class);
        $summary = $products->findActiveBySku($organization, ' ca-recette ');
        $this->assertInstanceOf(ProductSummary::class, $summary);
        $this->assertSame($product, $summary->id);
        $this->assertSame('000123', $summary->barcode);
        $this->assertSame('stockable', $summary->type);
        $this->assertTrue($summary->isStockable());
        $this->assertFalse($summary->archived);
        $this->assertSame('PC', app(UnitQuery::class)->findUnit($organization, $summary->unitId)->code);
        $this->assertFalse($products->findActive($organization, $service)->isStockable());
        $this->getJson(self::API.'products/'.$product)->assertOk()
            ->assertJsonMissingPath('availability')->assertJsonMissingPath('quantity');

        $this->post(route('catalog.products.archive', $product))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNull($products->findActive($organization, $product));
        $this->assertNull($products->findActiveBySku($organization, 'CA-RECETTE'));
        $this->assertSame([], $products->searchActive($organization, '000123'));
        $this->assertTrue($products->findHistorical($organization, $product)->archived);
        $this->assertNull(app(PriceResolver::class)->resolve($organization, $product, '10', new DateTimeImmutable('2026-12-12')));
    }

    public function test_ventes_and_achats_can_resolve_the_same_catalog_price_deterministically(): void
    {
        $organization = $this->firstWorkspace();
        $this->install();
        $this->grantCatalogPermissions();

        $unit = $this->create('units', ['name' => 'Pièce', 'code' => 'PC']);
        $tax = $this->create('tax-rates', ['name' => 'Taxe fictive', 'rate' => '7.125']);
        $product = $this->createProduct($unit, ['tax_rate_id' => $tax]);
        $general = $this->create('price-lists', ['name' => 'Volume', 'priority' => 20]);
        $client = $this->create('price-lists', ['name' => 'Client', 'priority' => 1]);
        $rule = ['product_id' => $product, 'price_list_id' => $general, 'min_qty' => '10',
            'unit_price' => '900', 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-31'];
        $ties = [$this->create('price-rules', $rule), $this->create('price-rules', $rule)];
        $clientRule = $this->create('price-rules', [
            'price_list_id' => $client, 'unit_price' => '800', 'customer_id' => 'client-fictif',
        ] + $rule);

        $resolver = app(PriceResolver::class);
        $end = new DateTimeImmutable('2026-12-31');
        $purchasing = $resolver->resolve($organization, $product, '10', $end);
        $this->assertSame(min($ties), $purchasing->ruleId);
        $this->assertSame('900.00', $purchasing->unitPriceExclTax);
        $this->assertSame('XAF', $purchasing->currency);
        $this->assertSame('7.125', app(TaxRateQuery::class)->findTaxRate($organization, $tax)->rate);
        $this->assertSame('64.13', $purchasing->unitTax);
        $this->assertSame('964.13', $purchasing->unitPriceInclTax);
        $this->assertSame('price_list', $purchasing->source);
        $this->assertSame($general, $purchasing->priceListId);
        $this->assertEquals($purchasing, $resolver->resolve($organization, $product, '10', $end));
        $sales = $resolver->resolve($organization, $product, '10', $end, 'client-fictif');
        $this->assertSame($clientRule, $sales->ruleId);
        $this->assertSame('800.00', $sales->unitPriceExclTax);
        $this->assertSame('1000.00', $resolver->resolve($organization, $product, '9.999', $end)->unitPriceExclTax);
        $this->assertSame('standard', $resolver->resolve($organization, $product, '10', $end->modify('+1 day'))->source);
        $this->getJson(self::API.'products/'.$product.'/price?qty=10&date=2026-12-31&customer=client-fictif')
            ->assertOk()->assertJsonPath('unitPriceExclTax', $sales->unitPriceExclTax);
    }

    public function test_foreign_workspace_cannot_read_catalog_records_via_http_or_contracts(): void
    {
        $organization = $this->firstWorkspace();
        $this->install();
        $this->grantCatalogPermissions();
        $unit = $this->create('units', ['name' => 'Pièce', 'code' => 'PC']);
        $tax = $this->create('tax-rates', ['name' => 'Taxe fictive', 'rate' => '7.125']);
        $product = $this->createProduct($unit, ['tax_rate_id' => $tax]);

        $other = (string) Str::uuid();
        DB::table('base_organizations')->insert(['id' => $other, 'key' => 'recette-b']);
        $membership = DB::table('base_memberships')->insertGetId([
            'organization_id' => $other, 'user_id' => auth()->id(),
        ]);
        DB::table('base_membership_roles')->insert([
            'membership_id' => $membership, 'role_id' => DB::table('base_roles')->where('code', 'admin')->value('id'),
        ]);
        $this->withSession(['organization_id' => $other]);
        $this->install();
        $this->get(route('catalog.products.index'))->assertOk();
        $this->getJson(self::API.'products/'.$product)->assertNotFound();
        $this->getJson(self::API.'products/'.$product.'/price')->assertNotFound();
        $this->postJson(self::API.'products/'.$product.'/archive')->assertNotFound();

        $products = app(ProductQuery::class);
        $this->assertNull($products->findActive($other, $product));
        $this->assertNull($products->findHistorical($other, $product));
        $this->assertNull($products->findActiveBySku($other, 'CA-RECETTE'));
        $this->assertSame([], $products->searchActive($other, 'CA-RECETTE'));
        $this->assertNull(app(UnitQuery::class)->findUnit($other, $unit));
        $this->assertNull(app(TaxRateQuery::class)->findTaxRate($other, $tax));
        $this->assertNull(app(PriceResolver::class)->resolve($other, $product, '10', new DateTimeImmutable('2026-12-12')));
        $this->assertSame($product, $products->findActive($organization, $product)->id);
    }
}
