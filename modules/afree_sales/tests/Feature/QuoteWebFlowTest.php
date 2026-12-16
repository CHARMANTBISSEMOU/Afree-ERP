<?php

declare(strict_types=1);

namespace Afree\Sales\Tests\Feature;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Inventory\Tests\Support\InventoryTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class QuoteWebFlowTest extends TestCase
{
    use InventoryTestHelpers;
    use RefreshDatabase;

    public function test_brouillon_client_et_tarif_reels_puis_acceptation_sans_perte_de_donnees(): void
    {
        $org = $this->createOrganization();
        $this->setModuleState($org, 'afree_sales', 'active');
        $this->setModuleState($org, 'afree_partners', 'active');
        $permissions = [
            ModuleLifecycle::permission('afree_sales'), 'sales.quote.read', 'sales.quote.create',
            'sales.quote.update', 'sales.quote.send', 'sales.quote.accept', 'sales.quote.reject',
        ];
        $this->loginWithPermissions($org, $permissions);
        $unit = $this->createCatalogUnit();
        $product = $this->createCatalogProduct($unit);
        $service = $this->createCatalogProduct($unit, [
            'sku' => 'SRV-RELIURE', 'name' => 'Reliure de dossier', 'type' => 'service', 'standard_price' => '1500',
        ]);
        $customer = $this->customer($org);
        $this->get(route('sales.quotes.create'))->assertOk()
            ->assertSee('Papeterie test')->assertSee('Cahier test')->assertSee('Reliure de dossier')
            ->assertSee('SRV-RELIURE')->assertSee('Ajouter un article');
        $this->get(route('sales.quotes.products.search', ['search' => 'SRV-RELIURE']))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $service)
            ->assertJsonPath('data.0.type', 'service');

        $payload = [
            'customer_id' => $customer, 'valid_until' => now()->addDays(10)->toDateString(),
            'lines' => [['product_id' => $product, 'quantity' => '30', 'discount_percent' => '0']],
        ];
        $this->post(route('sales.quotes.store'), $payload)->assertRedirect()->assertSessionHasNoErrors();
        $quote = DB::table('sales_quotes')->where('organization_id', $org)->first();
        $this->assertDatabaseHas('sales_quote_lines', ['quote_id' => $quote->id, 'quantity' => 30, 'unit_price_snapshot' => 1000]);
        $this->get(route('sales.quotes.show', $quote->id))->assertOk()->assertSee('30000');
        $payload['lines'][0]['discount_percent'] = '10';
        $this->patch(route('sales.quotes.update', $quote->id), $payload)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('sales_quote_lines', 1);
        $this->assertDatabaseHas('sales_quotes', ['id' => $quote->id, 'total' => 27000, 'status' => 'draft']);
        $this->post(route('sales.quotes.accept', $quote->id))->assertSessionHasErrors('devis');
        $this->post(route('sales.quotes.send', $quote->id))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('sales_quotes', ['id' => $quote->id, 'status' => 'sent']);

        $this->loginWithPermissions($org, [ModuleLifecycle::permission('afree_sales'), 'sales.quote.read']);
        $this->post(route('sales.quotes.accept', $quote->id))->assertForbidden();
        $this->loginWithPermissions($org, $permissions);
        $this->post(route('sales.quotes.accept', $quote->id))->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('sales.quotes.accept', $quote->id))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('sales_quotes', ['id' => $quote->id, 'status' => 'accepted', 'total' => 27000]);
        $this->patch(route('sales.quotes.update', $quote->id), $payload)->assertSessionHasErrors('devis');

        $other = $this->createOrganization();
        $this->setModuleState($other, 'afree_sales', 'active');
        $this->setModuleState($other, 'afree_partners', 'active');
        $this->loginWithPermissions($other, $permissions);
        $this->get(route('sales.quotes.show', $quote->id))->assertNotFound();
        $this->post(route('sales.quotes.accept', $quote->id))->assertNotFound();
        $this->post(route('sales.quotes.store'), $payload)->assertSessionHasErrors('devis');
        $this->assertDatabaseCount('sales_quotes', 1);
    }

    public function test_draft_accepts_custom_prices_and_leaves_catalog_prices_untouched(): void
    {
        $org = $this->createOrganization();
        $this->setModuleState($org, 'afree_sales', 'active');
        $this->setModuleState($org, 'afree_partners', 'active');
        $permissions = [ModuleLifecycle::permission('afree_sales'), 'sales.quote.read', 'sales.quote.create', 'sales.quote.update'];
        $this->loginWithPermissions($org, $permissions);
        $product = $this->createCatalogProduct($this->createCatalogUnit());
        $payload = [
            'customer_id' => $this->customer($org),
            'valid_until' => now()->addDays(10)->toDateString(),
            'lines' => [['product_id' => $product, 'quantity' => '3', 'discount_percent' => '10', 'unit_price' => '2000,00']],
        ];

        $this->get(route('sales.quotes.create'))->assertOk()->assertSee('Prix unitaire HT')->assertSee('data-unit-price', false);
        $this->post(route('sales.quotes.store'), $payload)->assertRedirect()->assertSessionHasNoErrors();
        $id = DB::table('sales_quotes')->where('organization_id', $org)->value('id');
        $this->assertDatabaseHas('sales_quote_lines', ['quote_id' => $id, 'unit_price_snapshot' => 2000]);
        $this->assertDatabaseHas('sales_quotes', ['id' => $id, 'total' => 5400]);
        $this->assertDatabaseHas('catalog_products', ['id' => $product, 'standard_price' => 1000]);

        $edit = route('sales.quotes.edit', $id);
        $update = route('sales.quotes.update', $id);
        $this->get($edit)->assertOk()->assertSee('value="2000"', false);
        $payload['lines'][0]['unit_price'] = '2000,50';
        $this->from($edit)->patch($update, $payload)->assertRedirect($edit)->assertSessionHasErrors('devis');
        $this->get($edit)->assertSee('value="2000,50"', false);
        $this->assertDatabaseHas('sales_quotes', ['id' => $id, 'total' => 5400]);

        $payload['lines'][0]['unit_price'] = '-1';
        $this->patchJson($update, $payload)->assertUnprocessable()->assertJsonValidationErrors('lines.0.unit_price');
        $payload['lines'][0]['unit_price'] = '0';
        $this->patch($update, $payload)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('sales_quote_lines', ['quote_id' => $id, 'unit_price_snapshot' => 0]);

        $payload['lines'][0]['unit_price'] = '';
        $this->patch($update, $payload)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('sales_quote_lines', ['quote_id' => $id, 'unit_price_snapshot' => 1000]);
        $this->assertDatabaseHas('sales_quotes', ['id' => $id, 'total' => 2700]);

        $this->loginWithPermissions($org, [ModuleLifecycle::permission('afree_sales'), 'sales.quote.read']);
        $this->get($edit)->assertForbidden();
        $this->patch($update, $payload)->assertForbidden();
    }

    public function test_quick_customer_creation_uses_the_real_partner_route_and_keeps_quote_permissions(): void
    {
        $org = $this->createOrganization();
        $other = $this->createOrganization();
        foreach ([$org, $other] as $organization) {
            $this->setModuleState($organization, 'afree_sales', 'active');
            $this->setModuleState($organization, 'afree_partners', 'active');
        }
        $salesAccess = [ModuleLifecycle::permission('afree_sales'), 'sales.quote.read', 'sales.quote.create'];
        $partnerAccess = [ModuleLifecycle::permission('afree_partners'), 'partners.customer.create'];
        $this->loginWithPermissions($org, [...$salesAccess, ...$partnerAccess]);

        $newClient = ['name' => 'Résidence du devis', 'kind' => 'company', 'is_customer' => true];
        $this->get(route('sales.quotes.create'))->assertOk()
            ->assertSee('Créer un client sans quitter le devis')->assertSee(route('partners.customers.store'));
        $this->postJson(route('partners.customers.store'), ['kind' => 'company'])->assertUnprocessable();
        $created = $this->postJson(route('partners.customers.store'), $newClient)->assertCreated()->json('data.id');
        $searchUrl = route('sales.quotes.customers.search', ['search' => 'Résidence du devis']);
        $this->getJson($searchUrl)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $created);

        $product = $this->createCatalogProduct($this->createCatalogUnit());
        $this->post(route('sales.quotes.store'), [
            'customer_id' => $created,
            'valid_until' => now()->addDays(10)->toDateString(),
            'notes' => 'Texte déjà saisi avant création',
            'lines' => [['product_id' => $product, 'quantity' => '3', 'discount_percent' => '0']],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('sales_quotes', ['organization_id' => $org, 'customer_id' => $created, 'notes' => 'Texte déjà saisi avant création', 'total' => 3000]);

        $this->loginWithPermissions($org, $salesAccess);
        $this->get(route('sales.quotes.create'))->assertOk()->assertDontSee('Créer un client sans quitter le devis');
        $this->postJson(route('partners.customers.store'), $newClient)->assertForbidden();
        $this->loginWithPermissions($org, [ModuleLifecycle::permission('afree_sales'), 'sales.quote.read']);
        $this->getJson($searchUrl)->assertForbidden();
        $this->loginWithPermissions($other, $salesAccess);
        $this->getJson($searchUrl)->assertOk()->assertJsonCount(0, 'data');
    }

    private function customer(string $org): string
    {
        $id = (string) Str::uuid();
        DB::table('partners_partners')->insert([
            'id' => $id, 'organization_id' => $org, 'reference' => 'CLI-DEV',
            'name' => 'Papeterie test', 'kind' => 'company', 'is_customer' => true,
            'is_supplier' => false, 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        return $id;
    }
}
