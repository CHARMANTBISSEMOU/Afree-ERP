<?php

declare(strict_types=1);

namespace Afree\Inventory\Tests\Feature;

use Afree\Inventory\Infrastructure\Models\StockAdjustment;
use Afree\Inventory\Tests\Support\InventoryTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

final class AdjustmentTest extends TestCase
{
    use InventoryTestHelpers;
    use RefreshDatabase;

    private const WEB = '/espace/afree_inventory/';
    private const API = '/api/v1/inventory/';

    private const ALL = [
        'inventory.stock.read',
        'inventory.warehouse.manage',
        'inventory.adjustment.create',
        'inventory.adjustment.validate',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('i', 32))]);
        $this->app->setLocale('fr');
    }

    /** Prépare une entreprise avec un entrepôt actif et un article stockable. */
    private function prepare(): array
    {
        $org = $this->createOrganization();
        $this->loginWithPermissions($org, self::ALL);

        $warehouse = $this->postJson(self::API.'warehouses', ['code' => 'MAG', 'name' => 'Magasin'])
            ->assertCreated()->json('data.id');
        $unit = $this->createCatalogUnit();
        $product = $this->createCatalogProduct($unit, ['sku' => 'CAH-0001']);

        return [$org, $warehouse, $product, $unit];
    }

    public function test_permissions_are_checked_on_screens_and_api(): void
    {
        [$org] = $this->prepare();

        // Sans droit métier : tout est refusé.
        $this->loginWithPermissions($org, []);
        $this->get(self::WEB.'inventaires')->assertForbidden();
        $this->getJson(self::API.'adjustments')->assertForbidden();

        // Lecteur : peut consulter, mais ni ouvrir ni compter.
        $this->loginWithPermissions($org, ['inventory.stock.read']);
        $this->get(self::WEB.'inventaires')->assertOk();
        $this->get(self::WEB.'inventaires/nouveau')->assertForbidden();
        $this->postJson(self::API.'adjustments', ['warehouse_id' => (string) \Illuminate\Support\Str::uuid(), 'reason' => 'x'])
            ->assertForbidden();
    }

    public function test_draft_count_recount_and_cancel(): void
    {
        [, $warehouse, $product] = $this->prepare();
        $year = now()->format('Y');

        $adjustment = $this->postJson(self::API.'adjustments', ['warehouse_id' => $warehouse, 'reason' => 'Inventaire annuel'])
            ->assertCreated()
            ->assertJsonPath('reference', "INV-{$year}-0001")
            ->assertJsonPath('status', 'draft')
            ->json('id');

        // Comptage par identifiant produit : stock théorique 0, compté 8, écart +8.
        $this->postJson(self::API."adjustments/{$adjustment}/lines", ['product_id' => $product, 'counted_qty' => '8', 'reason' => 'Comptage'])
            ->assertCreated()
            ->assertJsonPath('expected_qty', '0.000')
            ->assertJsonPath('counted_qty', '8.000')
            ->assertJsonPath('difference_qty', '8.000');

        // Recomptage : la ligne est corrigée, pas dupliquée.
        $this->postJson(self::API."adjustments/{$adjustment}/lines", ['product_id' => $product, 'counted_qty' => '6'])
            ->assertCreated()
            ->assertJsonPath('difference_qty', '6.000');
        $this->getJson(self::API."adjustments/{$adjustment}")
            ->assertOk()
            ->assertJsonCount(1, 'lines')
            ->assertJsonPath('lines.0.sku', 'CAH-0001');

        // Compatibilité API : recompter par référence produit (SKU) corrige la même ligne, sans doublon.
        $this->postJson(self::API."adjustments/{$adjustment}/lines", ['sku' => 'CAH-0001', 'counted_qty' => '5'])
            ->assertCreated()
            ->assertJsonPath('product_id', $product)
            ->assertJsonPath('difference_qty', '5.000');
        $this->postJson(self::API."adjustments/{$adjustment}/lines", ['product_id' => $product, 'counted_qty' => '6'])
            ->assertCreated()->assertJsonPath('difference_qty', '6.000');
        $this->getJson(self::API."adjustments/{$adjustment}")
            ->assertOk()->assertJsonCount(1, 'lines')->assertJsonPath('lines.0.sku', 'CAH-0001');

        // Quantité négative, produit inconnu (par id ou par SKU), SKU et id contradictoires, ni l'un ni l'autre : refusés.
        $this->postJson(self::API."adjustments/{$adjustment}/lines", ['product_id' => $product, 'counted_qty' => '-3'])
            ->assertUnprocessable()->assertJsonPath('code', 'inventory.invalid_quantity');
        $this->postJson(self::API."adjustments/{$adjustment}/lines", ['product_id' => (string) \Illuminate\Support\Str::uuid(), 'counted_qty' => '1'])
            ->assertUnprocessable()->assertJsonPath('code', 'inventory.product_not_found');
        $this->postJson(self::API."adjustments/{$adjustment}/lines", ['sku' => 'INCONNU', 'counted_qty' => '1'])
            ->assertUnprocessable()->assertJsonPath('code', 'inventory.product_not_found');
        $this->postJson(self::API."adjustments/{$adjustment}/lines", ['sku' => 'CAH-0001', 'product_id' => (string) \Illuminate\Support\Str::uuid(), 'counted_qty' => '1'])
            ->assertUnprocessable()->assertJsonPath('code', 'inventory.product_mismatch');
        $this->postJson(self::API."adjustments/{$adjustment}/lines", ['counted_qty' => '1'])
            ->assertUnprocessable()->assertJsonValidationErrors(['product_id', 'sku']);
        $this->getJson(self::API."adjustments/{$adjustment}")->assertOk()->assertJsonCount(1, 'lines');

        // Annulation : l'inventaire devient figé.
        $this->postJson(self::API."adjustments/{$adjustment}/cancel")
            ->assertOk()->assertJsonPath('status', 'cancelled');
        $this->postJson(self::API."adjustments/{$adjustment}/lines", ['product_id' => $product, 'counted_qty' => '5'])
            ->assertUnprocessable()->assertJsonPath('code', 'inventory.adjustment_not_editable');

        // Le numéro suivant ne réutilise pas l'ancien.
        $this->postJson(self::API.'adjustments', ['warehouse_id' => $warehouse, 'reason' => 'Deuxième'])
            ->assertCreated()->assertJsonPath('reference', "INV-{$year}-0002");
    }

    public function test_service_and_missing_reason_are_refused(): void
    {
        [, $warehouse, , $unit] = $this->prepare();
        $service = $this->createCatalogProduct($unit, ['sku' => 'SRV-0001', 'type' => 'service']);

        $this->postJson(self::API.'adjustments', ['warehouse_id' => $warehouse, 'reason' => ''])
            ->assertUnprocessable();

        $adjustment = $this->postJson(self::API.'adjustments', ['warehouse_id' => $warehouse, 'reason' => 'Test'])
            ->assertCreated()->json('id');

        $this->postJson(self::API."adjustments/{$adjustment}/lines", ['product_id' => $service, 'counted_qty' => '1'])
            ->assertUnprocessable();
        $this->assertSame(0, StockAdjustment::find($adjustment)->lines()->count());
    }

    public function test_other_company_cannot_see_the_adjustment(): void
    {
        [, $warehouse] = $this->prepare();
        $adjustment = $this->postJson(self::API.'adjustments', ['warehouse_id' => $warehouse, 'reason' => 'Privé'])
            ->assertCreated()->json('id');

        $other = $this->createOrganization();
        $this->loginWithPermissions($other, self::ALL);

        $this->getJson(self::API."adjustments/{$adjustment}")->assertNotFound();
        $this->get(self::WEB."inventaires/{$adjustment}")->assertNotFound();
        $this->postJson(self::API."adjustments/{$adjustment}/cancel")->assertNotFound();
        $this->postJson(self::API.'adjustments', ['warehouse_id' => $warehouse, 'reason' => 'Vol'])
            ->assertNotFound()->assertJsonPath('code', 'inventory.warehouse_not_found');
    }

    public function test_screens_render_and_closed_adjustment_cannot_be_rewritten(): void
    {
        [, $warehouse, $product] = $this->prepare();

        $this->get(self::WEB.'inventaires')->assertOk()->assertSee('Inventaires');
        $this->get(self::WEB.'inventaires/nouveau')->assertOk()->assertSee('Magasin');

        $this->post(self::WEB.'inventaires', ['warehouse_id' => $warehouse, 'reason' => 'Écran'])
            ->assertRedirect();
        $adjustment = StockAdjustment::query()->firstOrFail();
        // Le comptage se fait en choisissant l'article dans une liste (product_id), plus en tapant un SKU.
        $this->get(self::WEB."inventaires/{$adjustment->id}")->assertOk()->assertSee($adjustment->reference)
            ->assertSee('name="product_id"', false)->assertSee('CAH-0001 · Cahier test')
            ->assertDontSee('name="sku"', false);
        $this->post(self::WEB."inventaires/{$adjustment->id}/lignes", ['product_id' => $product, 'counted_qty' => '4'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, $adjustment->lines()->count());
        $this->post(self::WEB."inventaires/{$adjustment->id}/lignes", ['counted_qty' => '4'])
            ->assertSessionHasErrors('product_id');

        $this->post(self::WEB."inventaires/{$adjustment->id}/annuler")->assertRedirect();

        // Même en passant par le modèle, un inventaire annulé ne se réécrit pas.
        $this->expectException(LogicException::class);
        $adjustment->refresh()->update(['reason' => 'Modifié']);
    }
}
