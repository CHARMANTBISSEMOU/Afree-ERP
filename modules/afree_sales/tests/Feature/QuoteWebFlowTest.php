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

    private const LEGACY = '/espace/afree_sales/devis';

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

        $this->get(self::LEGACY)->assertOk();
        $this->get(self::LEGACY.'/nouveau')->assertOk()->assertSee('Ajouter un article');
        $this->get(self::LEGACY.'/articles?search=SRV-RELIURE')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $service);

        $payload = [
            'customer_id' => $customer, 'valid_until' => now()->addDays(10)->toDateString(),
            'lines' => [['product_id' => $product, 'quantity' => '30', 'discount_percent' => '0']],
        ];
        $this->post(route('sales.quotes.store'), $payload)->assertRedirect()->assertSessionHasNoErrors();
        $quote = DB::table('sales_quotes')->where('organization_id', $org)->first();
        $this->assertDatabaseHas('sales_quote_lines', ['quote_id' => $quote->id, 'quantity' => 30, 'unit_price_snapshot' => 1000]);
        $this->get(route('sales.quotes.show', $quote->id))->assertOk()->assertSee('30000');
        $this->get(self::LEGACY.'/'.$quote->id)->assertOk()->assertSee($quote->number)->assertSee('30000');
        $this->get(self::LEGACY.'/'.$quote->id.'/modifier')->assertOk();
        $payload['lines'][0]['discount_percent'] = '10';
        $this->patch(self::LEGACY.'/'.$quote->id, $payload)->assertRedirect(route('sales.quotes.show', $quote->id))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('sales_quote_lines', 1);
        $this->assertDatabaseHas('sales_quotes', ['id' => $quote->id, 'total' => 27000, 'status' => 'draft']);
        $this->post(route('sales.quotes.accept', $quote->id))->assertSessionHasErrors('devis');
        $this->post(self::LEGACY.'/'.$quote->id.'/envoyer')->assertRedirect(route('sales.quotes.show', $quote->id))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('sales_quotes', ['id' => $quote->id, 'status' => 'sent']);

        $this->loginWithPermissions($org, [ModuleLifecycle::permission('afree_sales'), 'sales.quote.read']);
        $this->post(route('sales.quotes.accept', $quote->id))->assertForbidden();
        $this->post(self::LEGACY.'/'.$quote->id.'/accepter')->assertForbidden();
        $this->loginWithPermissions($org, [ModuleLifecycle::permission('afree_sales'), 'sales.quote.create', 'sales.quote.accept']);
        $this->get(self::LEGACY.'/articles?search=SRV-RELIURE')->assertForbidden();
        $this->post(self::LEGACY.'/'.$quote->id.'/accepter')->assertForbidden();
        $this->loginWithPermissions($org, $permissions);
        $this->post(self::LEGACY.'/'.$quote->id.'/accepter')->assertRedirect(route('sales.quotes.show', $quote->id))->assertSessionHasNoErrors();
        $this->post(route('sales.quotes.accept', $quote->id))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('sales_quotes', ['id' => $quote->id, 'status' => 'accepted', 'total' => 27000]);
        $this->patch(route('sales.quotes.update', $quote->id), $payload)->assertSessionHasErrors('devis');

        $other = $this->createOrganization();
        $this->setModuleState($other, 'afree_sales', 'active');
        $this->setModuleState($other, 'afree_partners', 'active');
        $this->loginWithPermissions($other, $permissions);
        $this->get(route('sales.quotes.show', $quote->id))->assertNotFound();
        $this->get(self::LEGACY.'/'.$quote->id)->assertNotFound();
        $this->post(route('sales.quotes.accept', $quote->id))->assertNotFound();
        $this->post(route('sales.quotes.store'), $payload)->assertSessionHasErrors('devis');
        $this->assertDatabaseCount('sales_quotes', 1);

        $this->loginWithPermissions($org, $permissions);
        $this->post(self::LEGACY, $payload)->assertRedirect()->assertSessionHasNoErrors();
        $second = DB::table('sales_quotes')->where('organization_id', $org)->where('id', '!=', $quote->id)->first();
        $this->post(self::LEGACY.'/'.$second->id.'/envoyer')->assertRedirect()->assertSessionHasNoErrors();
        $this->post(self::LEGACY.'/'.$second->id.'/refuser')->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('sales_quotes', ['id' => $second->id, 'status' => 'refused']);
    }

    public function test_catalog_shortcut_only_appears_with_product_creation_permission(): void
    {
        $org = $this->createOrganization();
        $this->setModuleState($org, 'afree_sales', 'active');
        $this->setModuleState($org, 'afree_partners', 'active');
        $this->setModuleState($org, 'afree_catalog', 'active');

        $sales = [ModuleLifecycle::permission('afree_sales'), 'sales.quote.read', 'sales.quote.create'];
        $catalog = [ModuleLifecycle::permission('afree_catalog'), 'catalog.product.read', 'catalog.product.create'];
        $href = route('catalog.products.create');

        $this->loginWithPermissions($org, array_merge($sales, [ModuleLifecycle::permission('afree_catalog'), 'catalog.product.read']), false);
        $this->get(self::LEGACY.'/nouveau')->assertOk()->assertDontSee($href);
        $this->get($href)->assertForbidden();

        $this->loginWithPermissions($org, array_merge($sales, $catalog), false);
        $this->get($href)->assertOk();
        $this->get(self::LEGACY.'/nouveau')->assertOk()
            ->assertSee('href="'.$href.'" target="_blank" rel="noopener"', false);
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
