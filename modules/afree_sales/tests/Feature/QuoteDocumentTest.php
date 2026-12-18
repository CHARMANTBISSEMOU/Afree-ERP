<?php

declare(strict_types=1);

namespace Afree\Sales\Tests\Feature;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Inventory\Tests\Support\InventoryTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class QuoteDocumentTest extends TestCase
{
    use InventoryTestHelpers;
    use RefreshDatabase;

    private const LOGO = 'iVBORw0KGgoAAAANSUhEUgAAABgAAAAMCAIAAAD3UuoiAAAAIUlEQVR4nGP8//8/AyHAyEhQCQMTYSXEgVGDRg0angYBAGdhAxdjc+YrAAAAAElFTkSuQmCC';

    public function test_reference_is_monthly_per_organization_without_renumbering_existing_quotes(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 15));
        [$org, $payload] = $this->prepareQuote();

        $this->post(route('sales.quotes.store'), $payload)->assertRedirect()->assertSessionHasNoErrors();
        $first = DB::table('sales_quotes')->where('organization_id', $org)->value('id');
        $this->assertDatabaseHas('sales_quotes', ['id' => $first, 'number' => 'DEV-2612-001']);
        $this->post(route('sales.quotes.store'), $payload)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('sales_quotes', ['organization_id' => $org, 'number' => 'DEV-2612-002']);

        $historical = 'DEV-'.strtoupper($first);
        DB::table('sales_quotes')->where('id', $first)->update(['number' => $historical]);
        $this->patch(route('sales.quotes.update', $first), $payload)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('sales_quotes', ['id' => $first, 'number' => $historical]);

        $this->travelTo(now()->setDate(2027, 1, 1));
        $payload['valid_until'] = now()->addDays(10)->toDateString();
        $this->post(route('sales.quotes.store'), $payload)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('sales_quotes', ['organization_id' => $org, 'number' => 'DEV-2701-001']);

        [$other, $otherPayload] = $this->prepareQuote();
        $this->post(route('sales.quotes.store'), $otherPayload)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('sales_quotes', ['organization_id' => $other, 'number' => 'DEV-2701-001']);
    }

    public function test_quote_pdf_download_respects_read_rights_and_isolation_and_embeds_the_logo(): void
    {
        [$org, $payload] = $this->prepareQuote();
        $this->put('/organisation/profil', [
            'raison_sociale' => 'Dorf Super', 'devise' => 'XAF',
            'logo' => UploadedFile::fake()->createWithContent('logo.png', base64_decode(self::LOGO, true)),
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('sales.quotes.store'), $payload)->assertRedirect()->assertSessionHasNoErrors();
        $quote = DB::table('sales_quotes')->where('organization_id', $org)->first();
        $url = route('sales.quotes.pdf', $quote->id);
        $this->get(route('sales.quotes.show', $quote->id))->assertOk()->assertSee($url);
        $this->loginWithPermissions($org, [ModuleLifecycle::permission('afree_sales'), 'sales.quote.read']);
        $pdf = $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'attachment; filename="'.$quote->number.'.pdf"')->getContent();
        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertStringContainsString('/Subtype /Image', $pdf);
        $this->assertStringContainsString('/DeviceGray', $pdf);
        $this->assertStringContainsString('Dorf Super', $pdf);
        $this->assertStringContainsString('Cahier test', $pdf);

        $this->loginWithPermissions($org, [ModuleLifecycle::permission('afree_sales')]);
        $this->get($url)->assertForbidden();
        $other = $this->createOrganization();
        $this->setModuleState($other, 'afree_sales', 'active');
        $this->loginWithPermissions($other, [ModuleLifecycle::permission('afree_sales'), 'sales.quote.read']);
        $this->get($url)->assertNotFound();
    }

    /** @return array{string, array<string, mixed>} */
    private function prepareQuote(): array
    {
        $org = $this->createOrganization();
        $this->setModuleState($org, 'afree_sales', 'active');
        $this->setModuleState($org, 'afree_partners', 'active');
        $this->loginWithPermissions($org, [
            ModuleLifecycle::permission('afree_sales'), 'sales.quote.read', 'sales.quote.create', 'sales.quote.update',
            'org.profil.lire', 'org.profil.modifier',
        ]);
        $product = $this->createCatalogProduct($this->createCatalogUnit());
        $customer = (string) Str::uuid();
        DB::table('partners_partners')->insert([
            'id' => $customer, 'organization_id' => $org, 'reference' => 'CLI-DEV',
            'name' => 'Papeterie test', 'kind' => 'company', 'is_customer' => true,
            'is_supplier' => false, 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$org, [
            'customer_id' => $customer, 'valid_until' => now()->addDays(10)->toDateString(),
            'notes' => 'Livraison à convenir.',
            'lines' => [['product_id' => $product, 'quantity' => '3', 'discount_percent' => '0']],
        ]];
    }
}
