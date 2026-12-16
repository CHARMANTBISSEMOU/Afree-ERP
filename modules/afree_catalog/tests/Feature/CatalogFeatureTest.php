<?php
declare(strict_types=1);
namespace Afree\Catalog\Tests;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Catalog\Contracts\Events\{ProductArchived, ProductCreated, ProductPriceChanged, ProductUpdated};
use Afree\Catalog\Contracts\Services\{ProductQuery, TaxRateQuery, UnitQuery};
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\TestCase;

final class CatalogFeatureTest extends TestCase
{
    private const API = '/api/v1/catalog/';
    private const WEB = '/espace/afree_catalog/';

    protected function setUp(): void
    {
        parent::setUp();
        $connection = config('database.default');
        if ($connection === 'pgsql') {
            $this->assertMatchesRegularExpression('/^afree_m03_test_[a-z0-9_]+$/D', (string)DB::connection()->getDatabaseName());
            $schema = 'm03_'.str_replace('-', '', (string)Str::uuid());
            DB::statement('CREATE SCHEMA '.$schema);
            config(['database.connections.pgsql.search_path'=>$schema]);
            DB::purge('pgsql');
        } else {
            $this->assertSame('sqlite', $connection);
            $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        }
        $this->artisan('migrate')->assertSuccessful();
    }

    private function organization(): string
    {
        $id = (string)Str::uuid();
        DB::table('base_organizations')->insert(['id'=>$id, 'key'=>$id]);
        return $id;
    }

    private function login(string $org, bool $write = true, bool $cost = true): void
    {
        $role = $write ? 'admin' : 'catalog-reader';
        DB::table('base_roles')->insertOrIgnore(['code'=>$role]);
        $roleId = DB::table('base_roles')->where('code', $role)->value('id');
        $user = User::factory()->create();
        $membership = DB::table('base_memberships')->insertGetId(['organization_id'=>$org,'user_id'=>$user->id]);
        DB::table('base_membership_roles')->insert(['membership_id'=>$membership,'role_id'=>$roleId]);
        $this->actingAs($user)->withSession(['organization_id'=>$org]);
        $codes = ['afree.home.read','afree.modules.manage',ModuleLifecycle::permission('afree_catalog')];
        foreach ($codes as $code) {
            DB::table('base_permissions')->insertOrIgnore(['code'=>$code]);
            DB::table('base_role_permissions')->insertOrIgnore([
                'role_id'=>$roleId,'permission_id'=>DB::table('base_permissions')->where('code',$code)->value('id'),
            ]);
        }
        $codes = ['catalog.product.read'];
        if ($write) {
            $codes = [...$codes, 'catalog.product.create','catalog.product.update','catalog.product.archive',
                'catalog.price.update','catalog.category.manage','catalog.unit.manage','catalog.taxrate.manage'];
        }
        if ($write && $cost) {
            $codes[] = 'catalog.cost.read';
        }
        $args = [];
        if ($codes) {
            $args = ['--role'=>$role,'--grant'=>$codes];
        }
        $this->artisan('catalog:permissions', $args)->assertSuccessful();
    }

    private function install(): void
    {
        $this->post('/modules/afree_catalog/installer')->assertRedirect('/modules/afree_catalog/prete')->assertSessionHasNoErrors();
    }

    private function create(string $resource, array $fields): string
    {
        return $this->postJson(self::API.$resource, $fields)->assertCreated()->json('id');
    }

    private function item(string $unit, array $attributes = []): array
    {
        return $attributes + [
            'sku'=>'  ca-01 ', 'name'=>'Cahier recette', 'type'=>'stockable','unit_id'=>$unit,
            'barcode'=>'000543','standard_price'=>'1000','currency'=>'XAF',
        ];
    }

    public function test_photo_classification_and_reference_details_are_scoped(): void
    {
        $org = $this->organization();
        $this->login($org);
        $this->install();
        $unit = $this->create('units', ['name'=>'Ramette test','code'=>'RAM']);
        $category = $this->create('categories', ['name'=>'Papeterie test']);
        $tax = $this->create('tax-rates', ['name'=>'Taxe exemple','rate'=>'4.125']);
        $list = $this->create('price-lists', ['name'=>'Grossistes test','priority'=>1]);
        $this->getJson(self::API.'categories/'.$category)->assertOk()->assertJsonPath('name','Papeterie test')->assertJsonMissingPath('organization_id');
        $this->getJson(self::API.'price-lists/'.$list)->assertOk()->assertJsonPath('name','Grossistes test');
        $this->getJson(self::API.'categories/'.Str::uuid())->assertNotFound();

        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aQ1sAAAAASUVORK5CYII=');
        $fields = $this->item($unit, ['category_id'=>$category, 'tax_rate_id'=>$tax, 'name'=>'Produit illustré']);
        $this->post(self::WEB.'produits', $fields + ['article_image'=>UploadedFile::fake()->createWithContent('notice.txt','texte')])
            ->assertSessionHasErrors('article_image');
        $this->post(self::WEB.'produits', $fields + ['article_image'=>UploadedFile::fake()->createWithContent('cahier.png',$png)])
            ->assertRedirect()->assertSessionHasNoErrors();
        $id = (string)DB::table('catalog_products')->where('organization_id',$org)->value('id');
        $url = route('catalog.products.image', $id);
        $this->get($url)->assertOk()->assertHeader('Content-Type','image/png')->assertContent($png);
        $this->get(route('catalog.products.show',$id))->assertOk()->assertSee('Photo de Produit illustré')->assertSee($url);
        $this->get(route('catalog.products.index',['sort'=>'recent']))->assertOk()
            ->assertSee('Papeterie test')->assertSee('Ramette test')->assertSee('Taxe exemple');
        $this->getJson(self::API.'products/'.$id)->assertOk()->assertJsonMissingPath('content');

        $other = $this->organization();
        $this->login($other);
        $this->install();
        $this->get($url)->assertNotFound();
        $this->getJson(self::API.'categories/'.$category)->assertNotFound();
        $this->getJson(self::API.'price-lists/'.$list)->assertNotFound();

        $this->login($org, false, false);
        $this->get($url)->assertOk();
        $this->getJson(self::API.'price-lists/'.$list)->assertForbidden();
        $this->patch(self::WEB.'produits/'.$id, ['remove_image'=>'1'])->assertForbidden();
        $this->login($org);
        $this->patch(self::WEB.'produits/'.$id, ['remove_image'=>'1'])->assertRedirect()->assertSessionHasNoErrors();
        $this->get($url)->assertNotFound();
    }

    public function test_category_prefix_creates_short_sequential_references(): void
    {
        $org = $this->organization();
        $this->login($org);
        $this->install();
        $unit = $this->create('units', ['name'=>'Pièce','code'=>'PCE']);
        $category = $this->create('categories', ['name'=>'Cahiers','reference_prefix'=>'cah']);
        $this->postJson(self::API.'categories', ['name'=>'Copie','reference_prefix'=>'CAH'])
            ->assertUnprocessable()->assertJsonValidationErrors('reference_prefix');
        $this->getJson(self::API.'categories/'.$category)->assertOk()->assertJsonPath('reference_prefix','CAH');
        $fields = ['type'=>'stockable','unit_id'=>$unit,'category_id'=>$category];
        $this->post(self::WEB.'produits', $fields + ['name'=>'Cahier A4'])->assertRedirect()->assertSessionHasNoErrors();
        $this->post(self::WEB.'produits', $fields + ['name'=>'Cahier A5'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(['CAH-0001','CAH-0002'],
            DB::table('catalog_products')->where('organization_id',$org)->orderBy('sku')->pluck('sku')->all());
    }

    public function test_catalog_migrations_can_roll_back_and_reapply(): void
    {
        $migrations = dirname(__DIR__, 2).'/migrations';
        $this->artisan('migrate:rollback', ['--path'=>$migrations,'--realpath'=>true])->assertSuccessful();
        foreach (['categories','units','tax_rates','products','price_lists','price_list_items','product_images'] as $table) {
            $this->assertFalse(DB::getSchemaBuilder()->hasTable('catalog_'.$table), $table);
        }
        $this->assertTrue(DB::getSchemaBuilder()->hasTable('base_organizations'));
        $this->artisan('migrate', ['--path'=>$migrations,'--realpath'=>true])->assertSuccessful();
        $this->assertTrue(DB::getSchemaBuilder()->hasTable('catalog_product_images'));
    }

    public function test_existing_navigation_product_lifecycle_and_permissions(): void
    {
        $org = $this->organization();
        $this->login($org);
        $this->get(self::WEB.'produits')->assertNotFound();
        $this->install();
        $this->get('/accueil')->assertOk()->assertSee(self::WEB.'produits', false);
        $this->get(self::WEB.'produits')->assertOk()->assertSee('Aucun produit actif pour le moment');
        $this->get(self::WEB.'nouveau-produit')->assertOk()->assertSee('Référence interne');
        $this->get(self::WEB.'nouveau-service')->assertOk()->assertSee('Nouveau service');
        $this->get(self::WEB.'parametres?resource=units')->assertOk()->assertSee('Code');
        $this->post(self::WEB.'parametres/units', ['name'=>'Pièce','code'=>'PC'])->assertRedirect();
        $unit = DB::table('catalog_units')->where('organization_id',$org)->value('id');
        $this->post(self::WEB.'produits', $this->item($unit, ['purchase_cost'=>'120.25']))->assertRedirect();
        $id = DB::table('catalog_products')->where('organization_id',$org)->value('id');
        $this->get(self::WEB.'produits/'.$id)->assertOk()->assertSee('120.25')->assertSee('Prix normal');
        $this->get(self::WEB.'produits/'.$id.'/modifier')->assertOk()->assertSee('CA-01');
        $this->patch(self::WEB.'produits/'.$id, ['name'=>'Cahier modifié'])->assertRedirect();
        $this->get(self::WEB.'produits?barcode=000543')->assertOk()->assertSee('Cahier modifié');
        $this->get(self::WEB.'produits?barcode=543')->assertOk()->assertDontSee('Cahier modifié');
        $this->postJson(self::API.'products', $this->item($unit, ['sku'=>'Ca-01','barcode'=>'01']))
            ->assertUnprocessable()->assertJsonValidationErrors('sku');
        $this->create('products', $this->item($unit, ['type'=>'service','sku'=>'S-1','barcode'=>'002','name'=>'Service recette']));
        $this->create('products', $this->item($unit, ['type'=>'consumable','sku'=>'C-1','barcode'=>'003','name'=>'Consommable recette']));
        $this->get(self::WEB.'services')->assertOk()->assertSee('Service recette')->assertDontSee('Cahier modifié');
        $this->get(self::WEB.'produits')->assertOk()->assertSee('Consommable recette')->assertDontSee('Service recette');
        $this->login($org, false, false);
        $this->get(self::WEB.'produits/'.$id)->assertOk()->assertDontSee('120.25')->assertDontSee('Coût d’achat');
        $this->getJson(self::API.'products/'.$id)->assertOk()->assertJsonMissingPath('purchase_cost');
        $this->postJson(self::API.'products', $this->item($unit))->assertForbidden();
        $this->patchJson(self::API.'products/'.$id, ['name'=>'Interdit'])->assertForbidden();
        $this->postJson(self::API.'products/'.$id.'/archive')->assertForbidden();
        $this->get(self::WEB.'nouveau-produit')->assertForbidden();
        $this->get(self::WEB.'parametres')->assertForbidden();

        $other = $this->organization();
        $this->login($other);
        $this->install();
        $this->getJson(self::API.'products/'.$id)->assertNotFound();
        $this->getJson(self::API.'products/'.$id.'/price')->assertNotFound();
        $this->postJson(self::API.'products', $this->item($unit))->assertUnprocessable()->assertJsonValidationErrors('unit_id');
        $otherUnit = $this->create('units',['name'=>'Pièce','code'=>'PC']);
        $this->create('products', $this->item($otherUnit));
        $this->assertNull(app(ProductQuery::class)->findHistorical($other, $id));

        $this->login($org);
        $this->post(self::WEB.'produits/'.$id.'/archiver')->assertRedirect();
        $this->get(self::WEB.'produits?state=archived')->assertOk()->assertSee('Cahier modifié');
        $this->get(self::WEB.'produits/'.$id.'/modifier')->assertNotFound();
        $this->patchJson(self::API.'products/'.$id, ['name'=>'Fermé'])->assertNotFound();
        $this->getJson(self::API.'products/'.$id.'/price')->assertNotFound();
        $this->assertTrue(app(ProductQuery::class)->findHistorical($org,$id)->archived);
        $this->assertNull(app(ProductQuery::class)->findActive($org,$id));
        app(ModuleLifecycle::class)->apply($org,'afree_catalog','deactivate');
        $this->get(self::WEB.'produits')->assertNotFound();
        $this->getJson(self::API.'products/'.$id)->assertNotFound();
        $this->assertDatabaseHas('catalog_products',['id'=>$id,'organization_id'=>$org]);
        app(ModuleLifecycle::class)->apply($org,'afree_catalog','activate');
        $this->get(self::WEB.'produits/'.$id)->assertOk()->assertSee('Archivé');
    }

    public function test_dates_client_priority_exact_rounding_and_category_validation(): void
    {
        $org = $this->organization();
        $this->login($org);
        $this->install();
        $unit = $this->create('units',['name'=>'Pièce','code'=>'PC']);
        $tax = $this->create('tax-rates',['name'=>'Taux synthétique','rate'=>'7.125']);
        $parent = $this->create('categories',['name'=>'Papeterie']);
        $child = $this->create('categories',['name'=>'Cahiers','parent_id'=>$parent]);
        $this->patchJson(self::API.'categories/'.$parent, ['parent_id'=>$child])->assertUnprocessable()->assertJsonValidationErrors('parent_id');
        $id = $this->create('products', $this->item($unit, ['tax_rate_id'=>$tax,'category_id'=>$child]));
        $list = $this->create('price-lists',['name'=>'Volume','priority'=>20]);
        $otherList = $this->create('price-lists',['name'=>'Client','priority'=>1]);
        $rule = ['product_id'=>$id,'price_list_id'=>$list,'starts_on'=>'2026-12-01','ends_on'=>'2026-12-31','min_qty'=>'10','unit_price'=>'900'];
        $this->create('price-rules', $rule);
        $this->create('price-rules', ['customer_id'=>'client-opaque','price_list_id'=>$otherList,'unit_price'=>'800'] + $rule);
        $this->create('price-rules', ['price_list_id'=>$otherList,'unit_price'=>'850'] + $rule);
        $url = self::API.'products/'.$id.'/price';
        $this->getJson($url.'?qty=1&date=2026-12-12')->assertOk()->assertJson([
            'unitPriceExclTax'=>'1000.00','unitTax'=>'71.25','unitPriceInclTax'=>'1071.25','source'=>'standard','currency'=>'XAF',
        ]);
        $this->getJson($url.'?qty=10&date=2026-12-12')->assertOk()->assertJson([
            'unitPriceExclTax'=>'900.00','unitTax'=>'64.13','unitPriceInclTax'=>'964.13','source'=>'price_list','priceListId'=>$list,
        ]);
        $this->getJson($url.'?qty=10&date=2026-12-31&customer=client-opaque')->assertOk()->assertJsonPath('unitPriceExclTax','800.00');
        $this->getJson($url.'?qty=10&date=2027-01-01&customer=client-opaque')->assertOk()->assertJsonPath('unitPriceExclTax','1000.00');
        $this->getJson($url.'?qty=0')->assertUnprocessable()->assertJsonValidationErrors('qty');
        $this->get(self::WEB.'produits/'.$id.'?qty=10&date=2026-12-12')->assertOk()->assertSee('Volume')->assertSee('964.13 XAF');
        $this->get(self::WEB.'parametres?resource=price-rules')->assertOk()->assertSee('Quantité minimale');
        $this->assertSame($id, app(ProductQuery::class)->findActiveBySku($org,' ca-01 ')->id);
        $this->assertSame($id, app(ProductQuery::class)->searchActive($org,'000543')[0]->id);
        $this->assertSame('PC', app(UnitQuery::class)->findUnit($org,$unit)->code);
        $this->assertSame('7.125', app(TaxRateQuery::class)->findTaxRate($org,$tax)->rate);
    }

    public function test_events_wait_for_outer_commit_and_rollback_discards_them(): void
    {
        $org = $this->organization();
        $this->login($org);
        $this->install();
        $unit = $this->create('units',['name'=>'Pièce','code'=>'PC']);
        $seen = [];
        foreach ([ProductCreated::class,ProductUpdated::class,ProductPriceChanged::class,ProductArchived::class] as $class) {
            Event::listen($class, function ($event) use (&$seen): void {
                $seen[] = [$event::class,$event->organizationId,$event->productId];
            });
        }

        DB::beginTransaction();
        $this->create('products', $this->item($unit));
        $this->assertSame([], $seen);
        DB::rollBack();
        $this->assertSame([], $seen);
        $this->assertDatabaseCount('catalog_products', 0);

        DB::beginTransaction();
        $id = $this->create('products', $this->item($unit));
        $this->patchJson(self::API.'products/'.$id,['standard_price'=>'1001'])->assertOk();
        $this->postJson(self::API.'products/'.$id.'/archive')->assertNoContent();
        $this->assertSame([], $seen);
        DB::commit();
        $this->assertSame([
            [ProductCreated::class,$org,$id],[ProductUpdated::class,$org,$id],
            [ProductPriceChanged::class,$org,$id],[ProductArchived::class,$org,$id],
        ], $seen);
    }

    public function test_permission_edges_pagination_and_synthetic_seeder(): void
    {
        $org = $this->organization();
        $this->login($org, true, false);
        $this->install();
        app(\Afree\Catalog\Database\Seeders\CatalogDemoSeeder::class)->run($org);
        $demo = DB::table('catalog_products')->where('organization_id',$org)->first();
        $id = $demo->id;
        $this->getJson(self::API.'products/'.$id.'/price?qty=10&date=2026-12-12')
            ->assertOk()->assertJsonPath('unitPriceExclTax','900.00');
        $this->patchJson(self::API.'products/'.$id,['purchase_cost'=>'50'])->assertForbidden();
        $this->patchJson(self::API.'products/'.$id,['organization_id'=>(string)Str::uuid()])->assertUnprocessable();
        $this->getJson(self::API.'products/'.$id)->assertOk()->assertJsonMissingPath('purchase_cost');

        $list = $this->create('price-lists',['name'=>'Seuils','priority'=>10]);
        foreach (['5'=>'950','7'=>'930'] as $qty=>$price) {
            $this->create('price-rules',[
                'product_id'=>$id,'price_list_id'=>$list,'min_qty'=>(string)$qty,'unit_price'=>$price,
            ]);
        }
        $first = $this->create('price-rules',[
            'product_id'=>$id,'price_list_id'=>$list,'min_qty'=>'7','unit_price'=>'920',
        ]);
        $ids = DB::table('catalog_price_list_items')->where('price_list_id',$list)->where('min_qty','7')->orderBy('id')->pluck('id');
        $this->getJson(self::API.'products/'.$id.'/price?qty=7&date=2026-12-12')->assertOk()
            ->assertJsonPath('ruleId',$ids[0])->assertJsonPath('unitPriceExclTax',$ids[0] === $first ? '920.00' : '930.00');
        $this->getJson(self::API.'products/'.$id.'/price?qty=6&date=2026-12-12')->assertOk()->assertJsonPath('unitPriceExclTax','950.00');

        foreach (range(1, 26) as $number) {
            DB::table('catalog_products')->insert(\Afree\Catalog\Database\Factories\ProductFactory::sample($org, $demo->unit_id, [
                'sku'=>sprintf('P-%02d',$number), 'name'=>sprintf('Pagination %02d',$number), 'barcode'=>null,
            ]));
        }
        $this->getJson(self::API.'products?q=Pagination&page=2')->assertOk()->assertJsonPath('total',26)
            ->assertJsonCount(1,'data')->assertJsonPath('data.0.sku','P-26');
        $this->get(self::WEB.'produits?q=Pagination')->assertOk()->assertSee('Suivant')->assertDontSee('Pagination 26');
        $this->get(self::WEB.'produits?q=Pagination&page=2')->assertOk()->assertSee('Pagination 26')->assertSee('Précédent');

        $this->login($org, false, false);
        $updateRight = DB::table('base_permissions')->where('code', 'catalog.product.update')->value('id');
        $role = DB::table('base_roles')->where('code', 'catalog-reader')->value('id');
        DB::table('base_role_permissions')->insert(['role_id'=>$role,'permission_id'=>$updateRight]);
        $this->patchJson(self::API.'products/'.$id,['name'=>'Renommé'])->assertOk();
        $this->patchJson(self::API.'products/'.$id,['standard_price'=>'1'])->assertForbidden();
        $this->patchJson(self::API.'products/'.$id,['tax_rate_id'=>null])->assertForbidden();
    }


    public function test_product_page_searches_by_name_sku_or_exact_barcode_with_filters(): void
    {
        $org = $this->organization();
        $this->login($org);
        $this->install();
        $unit = $this->create('units', ['name'=>'Pièce', 'code'=>'PC']);
        $category = $this->create('categories', ['name'=>'Papeterie']);
        $product = $this->create('products', $this->item($unit, [
            'name'=>'Cahier A4 spirale', 'sku'=>'PAP-CA4', 'barcode'=>'000543', 'category_id'=>$category,
        ]));
        $this->create('products', $this->item($unit, [
            'name'=>'Cahier A5 souple', 'sku'=>'PAP-CA5', 'barcode'=>'00543', 'type'=>'consumable',
        ]));
        $archived = $this->create('products', $this->item($unit, [
            'name'=>'Cahier A4 archivé', 'sku'=>'PAP-OLD', 'barcode'=>'123', 'category_id'=>$category,
        ]));
        $this->postJson(self::API.'products/'.$archived.'/archive')->assertNoContent();

        $url = self::WEB.'produits';
        $this->get($url)->assertOk()
            ->assertSee('Rechercher un produit')->assertSee('Cahier A4, référence ou code-barres')
            ->assertSee('Réinitialiser')->assertSee('Cahier A4 spirale')->assertDontSee('Cahier A4 archivé');
        foreach (['Cahier A4','pap-ca4','000543'] as $term) {
            $this->get($url.'?'.http_build_query(['q'=>$term]))->assertOk()
                ->assertSee(route('catalog.products.show', $product), false)->assertDontSee('Cahier A5 souple');
        }
        $this->get($url.'?q=543')->assertOk()->assertDontSee('Cahier A4 spirale')->assertDontSee('Cahier A5 souple');
        $this->get($url.'?barcode=000543')->assertOk()->assertSee('Cahier A4 spirale')->assertDontSee('Cahier A5 souple');
        $this->get($url.'?'.http_build_query([
            'q'=>'Cahier','category'=>$category,'type'=>'stockable','state'=>'archived',
        ]))->assertOk()->assertSee('Cahier A4 archivé')->assertDontSee('Cahier A4 spirale')->assertDontSee('Cahier A5 souple');
        $this->get(self::WEB.'services')->assertOk()->assertSee('Rechercher un service')->assertDontSee('Rechercher un produit');
    }


    public function test_item_form_can_create_its_references_and_allocate_a_category_sku(): void
    {
        $org = $this->organization();
        $this->login($org);
        $this->install();
        $form = self::WEB.'nouveau-produit';
        $this->get($form)->assertOk()
            ->assertSee('Ajouter une catégorie')->assertSee('Ajouter une unité')->assertSee('Ajouter une taxe')
            ->assertSee('Référence interne')->assertSee('catalog-create-barcode');

        $unit = $this->create('units', ['name'=>'Pièce','code'=>'PC']);
        $category = $this->create('categories', ['name'=>'Papeterie']);
        $otherCategory = $this->create('categories', ['name'=>'Emballages']);
        $tax = $this->create('tax-rates', ['name'=>'Taux de recette','rate'=>'7.125']);
        $fields = ['type'=>'stockable','unit_id'=>$unit,'tax_rate_id'=>$tax];
        $index = self::WEB.'produits';
        foreach ([
            ['name'=>'Cahier auto','category_id'=>$category,'barcode'=>'000012'],
            ['name'=>'Cahier auto bis','category_id'=>$category],
            ['name'=>'Carton auto','category_id'=>$otherCategory],
            ['name'=>'Cahier manuel','category_id'=>$category,'sku'=>' manu-1 '],
        ] as $product) {
            $this->post($index, $product + $fields)->assertRedirect()->assertSessionHasNoErrors();
        }
        $items = DB::table('catalog_products')->where('organization_id', $org)->pluck('sku','name');
        $prefix = 'CAT-'.strtoupper(str_replace('-', '', $category)).'-';
        $otherPrefix = 'CAT-'.strtoupper(str_replace('-', '', $otherCategory)).'-';
        $this->assertSame($prefix.'0001', $items['Cahier auto']);
        $this->assertSame($prefix.'0002', $items['Cahier auto bis']);
        $this->assertSame($otherPrefix.'0001', $items['Carton auto']);
        $this->assertSame('MANU-1', $items['Cahier manuel']);
        $this->get($index.'?q=000012')->assertOk()->assertSee('Cahier auto')->assertDontSee('Cahier auto bis');
        $this->postJson(self::API.'products', ['name'=>'Sans identifiant'] + $fields)
            ->assertUnprocessable()->assertJsonValidationErrors('sku');

        $this->login($org, false, false);
        $this->get($form)->assertForbidden();
        $this->postJson(self::API.'tax-rates', ['name'=>'Refusée','rate'=>'1'])->assertForbidden();
    }

    public function test_special_prices_web_workflow_and_company_boundaries(): void
    {
        $org = $this->organization();
        $this->login($org);
        $this->install();
        $unit = $this->create('units', ['name'=>'Pièce', 'code'=>'PC']);
        $product = $this->create('products', $this->item($unit));
        $price = self::API.'products/'.$product.'/price';
        $screen = self::WEB.'tarifs-speciaux';
        $rule = ['product_id'=>$product, 'min_qty'=>'10', 'unit_price'=>'900',
            'starts_on'=>'2026-12-01', 'ends_on'=>'2026-12-31'];
        $form = ['name'=>'Volume cahiers', 'priority'=>'0'];
        $this->get($screen)->assertOk()->assertSee('Nouveau tarif')->assertSee('Tous les clients')
            ->assertSee('Ajouter une règle')->assertDontSee('Identifiant client');
        $this->from($screen)->post($screen, $form + ['rules'=>[$rule,
            ['ends_on'=>'2026-11-30'] + $rule]])->assertRedirect($screen)->assertSessionHasErrors('rules.1.ends_on');
        $this->assertDatabaseMissing('catalog_price_lists', ['organization_id'=>$org, 'name'=>$form['name']]);
        $this->from($screen)->post($screen, $form + ['rules'=>[['customer_id'=>'client-forge'] + $rule]])
            ->assertRedirect($screen)->assertSessionHasErrors('rules.0.customer_id');

        $seen = [];
        Event::listen(ProductPriceChanged::class, function (ProductPriceChanged $event) use (&$seen): void {
            $seen[] = [$event->organizationId, $event->productId];
        });
        $batch = $form + ['rules'=>[$rule, ['min_qty'=>'20', 'unit_price'=>'850'] + $rule]];
        DB::beginTransaction();
        $this->post($screen, $batch)->assertRedirect($screen)->assertSessionHasNoErrors();
        $this->assertSame([], $seen);
        DB::rollBack();
        $this->assertSame([], $seen);
        $this->assertDatabaseMissing('catalog_price_lists', ['organization_id'=>$org, 'name'=>$form['name']]);

        DB::beginTransaction();
        $this->post($screen, $batch)->assertRedirect($screen)->assertSessionHasNoErrors();
        $this->assertSame([], $seen);
        DB::commit();
        $this->assertSame([[$org, $product]], $seen);
        $list = DB::table('catalog_price_lists')->where('organization_id', $org)->where('name', $form['name'])->value('id');
        $this->get($screen)->assertOk()->assertSee('Volume cahiers')->assertSee('Réutiliser ce tarif')->assertSee('900.00');
        foreach (['qty=9&date=2026-12-12'=>'1000.00', 'qty=10&date=2026-12-12'=>'900.00',
            'qty=20&date=2026-12-12'=>'850.00', 'qty=10&date=2027-01-01'=>'1000.00'] as $query=>$expected) {
            $this->getJson($price.'?'.$query)->assertOk()->assertJsonPath('unitPriceExclTax', $expected);
        }
        $this->get($screen.'?list='.$list)->assertOk()->assertSee('Ajouter des règles à Volume cahiers');
        $this->post($screen, $form + ['price_list_id'=>$list, 'rules'=>[['min_qty'=>'30', 'unit_price'=>'800'] + $rule]])
            ->assertRedirect($screen)->assertSessionHasNoErrors();
        $this->getJson($price.'?qty=30&date=2026-12-12')->assertOk()->assertJsonPath('unitPriceExclTax', '800.00');

        $targeted = $this->create('price-rules', ['price_list_id'=>$list, 'customer_id'=>'client-interne', 'unit_price'=>'750'] + $rule);
        $this->get($screen.'?rule='.$targeted)->assertOk()->assertSee('Client ciblé (conservé)')->assertDontSee('client-interne');
        $edited = ['min_qty'=>'10', 'unit_price'=>'740', 'starts_on'=>'2026-12-01', 'ends_on'=>'2026-12-31'];
        $this->post($screen, $form + ['price_list_id'=>$list, 'rule_id'=>$targeted, 'rules'=>[$edited]])
            ->assertRedirect($screen)->assertSessionHasNoErrors();
        $this->getJson($price.'?qty=10&date=2026-12-12&customer=client-interne')->assertOk()
            ->assertJsonPath('unitPriceExclTax', '740.00');
        $this->get($screen.'?list='.$list.'&metadata=1')->assertOk()->assertSee('Modifier le tarif');
        $this->post($screen, ['name'=>'Cahiers par volume', 'priority'=>'3', 'price_list_id'=>$list])
            ->assertRedirect($screen)->assertSessionHasNoErrors();

        $other = $this->organization();
        $this->login($other);
        $this->install();
        $this->get($screen.'?list='.$list)->assertNotFound();
        $this->get($screen.'?rule='.$targeted)->assertNotFound();
        $this->get($screen)->assertOk()->assertDontSee('Cahiers par volume');
        $this->from($screen)->post($screen, $form + ['rules'=>[$rule]])
            ->assertRedirect($screen)->assertSessionHasErrors('rules.0.product_id');
        $this->post($screen, $form + ['price_list_id'=>$list])->assertNotFound();
        $this->login($org, write: false);
        $this->get($screen)->assertForbidden();
        $this->post($screen, $form + ['rules'=>[$rule]])->assertForbidden();
    }

    public function test_combined_release_uses_real_partner_forms_with_pilot_disabled(): void
    {
        if (!is_file(base_path("modules/afree_partners/module.json"))) {
            $this->markTestSkipped("Le manifeste Partenaires est requis pour ce scenario facultatif.");
        }
        $this->assertFalse(config('afree-module-providers.partners_pilot'));
        $org = $this->organization();
        $this->login($org);
        $this->post('/modules/afree_partners/installer')->assertRedirect('/modules/afree_partners/prete')->assertSessionHasNoErrors();
        $this->artisan('partners:permissions', ['--role'=>'admin'])->assertSuccessful();
        $partners = [];
        foreach ([
            ['clients', 'nouveau-client', 'Client recette', 'is_customer'],
            ['fournisseurs', 'nouveau-fournisseur', 'Fournisseur recette', 'is_supplier'],
        ] as [$resource, $form, $name, $flag]) {
            $this->get('/espace/afree_partners/'.$form)->assertOk()->assertSee('name="kind"', false);
            $partner = $this->postJson('/espace/afree_partners/'.$resource, [
                'kind'=>'company','name'=>$name,$flag=>true,
            ])->assertCreated()->assertJsonPath('data.'.$flag, true)->json('data.id');
            $partners[$flag] = $partner;
            $this->get('/espace/afree_partners/fiche/'.$partner)->assertOk()->assertSee($name);
        }
        $this->assertTrue(interface_exists(\Afree\Partners\Contracts\Services\CustomerQuery::class));
        $this->assertInstanceOf(\Afree\Partners\Infrastructure\Queries\EloquentCustomerQuery::class,
            app(\Afree\Partners\Contracts\Services\CustomerQuery::class));
        $this->assertInstanceOf(\Afree\Partners\Infrastructure\Queries\EloquentPartnerSearch::class,
            app(\Afree\Partners\Contracts\Services\PartnerSearch::class));
        $customers = app(\Afree\Partners\Contracts\Services\CustomerQuery::class);
        $customer = $customers->requireActive($org, $partners['is_customer']);
        $this->assertSame('Client recette', $customer->name);
        $this->assertNull($customers->findById($org, $partners['is_supplier']));

        $search = app(\Afree\Partners\Contracts\Services\PartnerSearch::class);
        foreach (['customer' => 'is_customer', 'supplier' => 'is_supplier'] as $role => $flag) {
            $results = $search->search($org, 'recette', $role);
            $this->assertCount(1, $results);
            $this->assertSame($partners[$flag], $results[0]->id);
        }

        $this->install();
        $this->get('/accueil')->assertOk()->assertSee('/espace/afree_catalog/produits', false);
        $this->get(self::WEB.'produits')->assertOk()->assertSee('Rechercher un produit');
        $this->get(self::WEB.'tarifs-speciaux')->assertOk()->assertSee('Tarifs spéciaux');
    }

    private function csvFile(string $rows): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('catalogue.csv', "\xEF\xBB\xBF".
            "sku;name;type;unit_code;category;barcode;description;standard_price;currency;tax\r\n".$rows);
    }

    public function test_catalog_csv_previews_confirms_and_exports_with_formula_protection(): void
    {
        $org = $this->organization();
        $this->login($org);
        $this->install();
        $this->create('units', ['name'=>'Sac', 'code'=>'Sac']);
        $this->create('categories', ['name'=>'Céréales']);
        $this->create('tax-rates', ['name'=>'TVA 19,25 %', 'rate'=>'19.25']);

        $this->get(self::WEB.'produits')->assertOk()->assertSee('Importer CSV')->assertSee('Exporter CSV');
        $this->get(self::WEB.'produits/modele-csv')->assertDownload('modele-catalogue-products.csv');
        Event::fake([ProductCreated::class]);
        $result = $this->post(self::WEB.'produits/importer-csv', [
            'csv'=>$this->csvFile("riz-csv;=Formule;stockable;Sac;Céréales;000543;Riz blanc;3500,50;XAF;TVA 19,25 %\r\n"),
        ])->assertOk()->assertSee('1 fiche(s) prête(s) à importer.');
        $token = $result->viewData('token');
        $this->assertDatabaseMissing('catalog_products', ['sku'=>'RIZ-CSV']);
        Event::assertNotDispatched(ProductCreated::class);

        $this->post(self::WEB.'produits/importer-csv/confirmer', ['preview_token'=>$token])
            ->assertRedirect(self::WEB.'produits')->assertSessionHas('catalog_notice', '1 fiche(s) importée(s).');
        $this->assertDatabaseHas('catalog_products', ['organization_id'=>$org,'sku'=>'RIZ-CSV','name'=>'=Formule','barcode'=>'000543']);
        Event::assertDispatchedTimes(ProductCreated::class, 1);
        $this->post(self::WEB.'produits/importer-csv/confirmer', ['preview_token'=>$token])->assertConflict();

        $csv = $this->get(self::WEB.'produits/exporter-csv')
            ->assertOk()->assertDownload('catalogue-products.csv')->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBFsku;name;type;", $csv);
        $this->assertStringContainsString("RIZ-CSV;'=Formule;stockable;Sac", $csv);
        $this->assertStringContainsString(';3500.50;XAF;', $csv);

        $this->post(self::WEB.'services/importer-csv', [
            'csv'=>$this->csvFile("SRV;Livraison;service;Sac;;;;;XAF;\r\n"),
        ])->assertOk()->assertSee('1 fiche(s) prête(s) à importer.');
    }

    public function test_catalog_csv_blocks_invalid_duplicate_and_stale_batches(): void
    {
        $org = $this->organization();
        $this->login($org);
        $this->install();
        $unit = $this->create('units', ['name'=>'Sac', 'code'=>'SAC']);
        $this->post(self::WEB.'produits/importer-csv', ['csv'=>$this->csvFile(
            "RIZ-CSV;Riz;stockable;SAC;;;;3500;XAF;\r\nriz-csv;Autre riz;stockable;SAC;;;;4000;XAF;\r\n".
            "BLE;Blé;stockable;Inconnue;;;;4000;XAF;\r\n",
        )])->assertOk()->assertSee('en double dans ce fichier')->assertSee('Code unité introuvable')
            ->assertDontSee('Confirmer l’import');
        $this->assertDatabaseCount('catalog_products', 0);

        $token = $this->post(self::WEB.'produits/importer-csv', ['csv'=>$this->csvFile(
            "RIZ-CSV;Riz;stockable;SAC;;;;3500;XAF;\r\nBLE;Blé;stockable;SAC;;;;4000;XAF;\r\n",
        )])->assertOk()->assertSee('2 fiche(s) prête(s)')->viewData('token');
        $this->create('products', $this->item($unit, ['sku'=>'BLE']));
        $this->from(self::WEB.'produits/importer-csv')->post(self::WEB.'produits/importer-csv/confirmer', ['preview_token'=>$token])
            ->assertRedirect(self::WEB.'produits/importer-csv')->assertSessionHasErrors('csv');
        $this->assertDatabaseCount('catalog_products', 1);
        $this->assertDatabaseMissing('catalog_products', ['sku'=>'RIZ-CSV']);
    }

    public function test_catalog_csv_enforces_access_and_keeps_other_companies_out_of_exports(): void
    {
        $this->login($this->organization());
        $this->install();
        $unit = $this->create('units', ['name'=>'Unité privée', 'code'=>'PRIV']);
        $this->create('products', $this->item($unit, ['sku'=>'PRIV-1']));
        $org = $this->organization();
        $this->login($org);
        $this->install();
        $this->post(self::WEB.'produits/importer-csv', ['csv'=>$this->csvFile(
            "RIZ-CSV;Riz;stockable;PRIV;;;;3500;XAF;\r\n",
        )])->assertOk()->assertSee('Code unité introuvable');

        $this->login($org, false);
        $this->get(self::WEB.'produits')->assertOk()->assertDontSee('Importer CSV')->assertSee('Exporter CSV');
        foreach (['importer-csv', 'modele-csv'] as $path) {
            $this->get(self::WEB.'produits/'.$path)->assertForbidden();
        }
        $this->post(self::WEB.'produits/importer-csv', ['csv'=>$this->csvFile('')])->assertForbidden();
        $this->post(self::WEB.'produits/importer-csv/confirmer', ['preview_token'=>str_repeat('x', 48)])->assertForbidden();
        $csv = $this->get(self::WEB.'produits/exporter-csv')->assertOk()->streamedContent();
        $this->assertStringNotContainsString('PRIV-1', $csv);
        $this->assertStringNotContainsString('purchase_cost', $csv);
    }
}
