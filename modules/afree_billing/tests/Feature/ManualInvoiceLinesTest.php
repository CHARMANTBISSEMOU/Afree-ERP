<?php

declare(strict_types=1);

namespace Afree\Billing\Tests\Feature;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Inventory\Tests\Support\InventoryTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class ManualInvoiceLinesTest extends TestCase
{
    use InventoryTestHelpers;
    use RefreshDatabase;

    public function test_accepts_multiple_lines_and_french_decimals_and_rejects_more_than_fifty(): void
    {
        $org = $this->billingOrganization();
        $this->loginWithPermissions($org, $this->billingRights());
        $customer = $this->customer($org);
        $lines = array_map(static fn (int $i) => [
            'label' => 'Article libre '.$i, 'quantity' => '1,5', 'unit_price' => '1000', 'tax_rate' => '5,5',
        ], range(1, 6));
        $link = route('billing.invoices.store');

        $tooMany = array_fill(0, 51, $lines[0]);
        $this->postJson($link, ['customer_id' => $customer, 'lines' => $tooMany])
            ->assertUnprocessable()->assertJsonValidationErrors('lines');

        $invalid = $lines;
        $invalid[5]['quantity'] = '0';
        $response = $this->from(route('billing.invoices.create'))->post($link, ['customer_id' => $customer, 'lines' => $invalid])
            ->assertRedirect(route('billing.invoices.create'))->assertSessionHasErrors('lines.5.quantity');
        $this->get($response->headers->get('Location'))->assertOk()
            ->assertViewHas('counterLines', []);
        $this->assertDatabaseCount('billing_invoices', 0);

        $this->postJson($link, ['customer_id' => $customer, 'lines' => $lines])
            ->assertCreated()->assertJsonPath('data.total_amount', 9498);
        $this->assertDatabaseCount('billing_invoice_lines', 6);
        $this->assertDatabaseHas('billing_invoice_lines', ['position' => 6, 'label' => 'Article libre 6', 'quantity' => 1.5]);
    }

    public function test_only_active_catalog_products_of_the_organization_can_supply_invoice_lines(): void
    {
        $org = $this->billingOrganization();
        $other = $this->billingOrganization();
        $this->loginWithPermissions($other, $this->billingRights());
        $foreign = $this->createCatalogProduct($this->createCatalogUnit(), ['sku' => 'AUTRE', 'name' => 'Article tiers']);
        $this->loginWithPermissions($org, $this->billingRights());
        $unit = $this->createCatalogUnit();
        $article = $this->createCatalogProduct($unit, ['sku' => 'ICI', 'name' => 'Article de cette organisation']);
        $inactive = $this->createCatalogProduct($unit, ['sku' => 'ARCH', 'name' => 'Article archivé']);
        DB::table('catalog_products')->where('id', $inactive)->update(['archived_at' => now()]);
        $customer = $this->customer($org);
        $this->getJson(route('billing.invoices.catalog-grid'))->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Article de cette organisation');
        $line = ['catalog_id' => $article, 'label' => 'Saisie contrefaite', 'quantity' => '2', 'unit_price' => '750', 'tax_rate' => '5'];
        $url = route('billing.invoices.store');
        foreach ([$foreign, $inactive] as $otherId) {
            $this->postJson($url, ['customer_id' => $customer, 'lines' => [array_replace($line, ['catalog_id' => $otherId])]])
                ->assertUnprocessable()->assertJsonValidationErrors('lines.0.catalog_id');
        }
        $this->loginWithPermissions($org, $this->billingRights(), includeCatalog: false);
        $this->get(route('billing.invoices.create'))->assertOk()->assertViewHas('catalogEnabled', false);
        $this->getJson(route('billing.invoices.catalog-grid'))->assertForbidden();
        $this->postJson($url, ['customer_id' => $customer, 'lines' => [$line]])
            ->assertUnprocessable()->assertJsonValidationErrors('lines.0.catalog_id');
        $this->assertDatabaseCount('billing_invoices', 0);

        $this->loginWithPermissions($org, $this->billingRights());
        $this->postJson($url, ['customer_id' => $customer, 'lines' => [$line]])
            ->assertCreated()->assertJsonPath('data.total_amount', 2000);
        $this->assertDatabaseHas('billing_invoice_lines', [
            'organization_id' => $org, 'label' => 'Article de cette organisation',
            'unit_price' => 1000, 'total_amount' => 2000,
        ]);
    }

    private function billingOrganization(): string
    {
        $id = $this->createOrganization();
        $this->setModuleState($id, 'afree_billing', 'active');

        return $id;
    }

    private function billingRights(): array
    {
        return [ModuleLifecycle::permission('afree_billing'), 'billing.invoice.create', 'billing.invoice.read'];
    }

    private function customer(string $org): string
    {
        $id = (string) Str::uuid();
        DB::table('partners_partners')->insert([
            'id' => $id, 'organization_id' => $org, 'reference' => 'CLI-01',
            'name' => 'Client de facture', 'is_customer' => true, 'status' => 'active',
        ]);

        return $id;
    }
}
