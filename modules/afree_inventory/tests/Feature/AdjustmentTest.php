<?php

declare(strict_types=1);

namespace Afree\Inventory\Tests\Feature;

use Afree\Inventory\Infrastructure\Models\StockAdjustment;
use Afree\Inventory\Tests\Support\InventoryTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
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
        'inventory.movement.create',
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

    public function test_physical_count_is_applied_once_and_reports_a_loss_from_the_web_screen(): void
    {
        [$org, $warehouse, $product] = $this->prepare();
        $this->receive($warehouse, $product, '10', 'count-initial');
        $id = $this->postJson(self::API.'adjustments', ['warehouse_id' => $warehouse, 'reason' => 'Comptage manuel'])
            ->assertCreated()->json('id');
        $url = self::WEB.'inventaires/'.$id;
        $this->post($url.'/lignes', ['product_id' => $product, 'counted_qty' => '7', 'reason' => 'Casse en rayon'])
            ->assertRedirect($url)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('inventory_stock_levels', ['product_id' => $product, 'physical_qty' => 10]);
        $this->get($url)->assertOk()->assertSee('Valider et ajuster le stock');

        $this->loginWithPermissions($org, ['inventory.adjustment.create']);
        $this->get($url)->assertOk()->assertDontSee('Valider et ajuster le stock');
        $this->post($url.'/valider')->assertForbidden();
        $this->loginWithPermissions($org, self::ALL);
        $this->post($url.'/valider')->assertRedirect($url)->assertSessionHasNoErrors();
        $this->postJson(self::API."adjustments/{$id}/validate")->assertOk()->assertJsonPath('status', 'validated');
        $record = StockAdjustment::findOrFail($id);
        $this->assertNotNull($record->validated_by);
        $movement = $record->lines()->sole()->movement_id;
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->assertDatabaseHas('inventory_movements', [
            'id' => $movement, 'organization_id' => $org, 'type' => 'adjustment_out', 'quantity' => 3,
            'source_reference' => $record->reference, 'reason' => 'Casse en rayon',
        ]);
        $this->assertDatabaseHas('inventory_stock_levels', ['product_id' => $product, 'physical_qty' => 7, 'reserved_qty' => 0]);
        $this->getJson(self::API."adjustments/{$id}")->assertOk()->assertJsonPath('lines.0.movement_id', $movement);
        $this->get($url)->assertOk()->assertSee('Casse en rayon')->assertDontSee('Valider et ajuster le stock');
        $this->get(self::WEB.'mouvements')->assertOk()->assertSee('Casse en rayon');

        $this->loginWithPermissions($this->createOrganization(), self::ALL);
        $this->post($url.'/valider')->assertNotFound();
        $this->postJson(self::API."adjustments/{$id}/validate")->assertNotFound();
    }

    public function test_stale_count_missing_loss_reason_and_reserved_units_block_validation(): void
    {
        [, $warehouse, $product] = $this->prepare();
        $this->receive($warehouse, $product, '10', 'guard-initial');
        $id = $this->postJson(self::API.'adjustments', ['warehouse_id' => $warehouse, 'reason' => 'Contre-comptage'])
            ->assertCreated()->json('id');
        $url = self::API.'adjustments/'.$id;
        $this->postJson($url.'/validate')->assertUnprocessable()->assertJsonPath('code', 'inventory.count_required');
        $this->postJson($url.'/lines', ['product_id' => $product, 'counted_qty' => '5'])->assertCreated();
        $this->postJson($url.'/validate')->assertUnprocessable()->assertJsonPath('code', 'inventory.loss_reason_required');
        $this->receive($warehouse, $product, '1', 'guard-receipt');
        $this->postJson($url.'/validate')->assertUnprocessable()->assertJsonPath('code', 'inventory.count_stale');

        // Fixture d'une réservation existante; le parcours de validation ne doit jamais la modifier.
        \Illuminate\Support\Facades\DB::table('inventory_stock_levels')->where('product_id', $product)
            ->update(['reserved_qty' => '6.000']);
        $this->postJson($url.'/lines', ['product_id' => $product, 'counted_qty' => '5', 'reason' => 'Perte'])->assertCreated();
        $this->postJson($url.'/validate')->assertUnprocessable()->assertJsonPath('code', 'inventory.count_below_reserved');
        $this->assertDatabaseHas('inventory_stock_levels', ['product_id' => $product, 'physical_qty' => 11, 'reserved_qty' => 6]);
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->getJson($url)->assertOk()->assertJsonPath('status', 'draft');

        $this->postJson($url.'/lines', ['product_id' => $product, 'counted_qty' => '12'])->assertCreated();
        $this->postJson($url.'/validate')->assertOk()->assertJsonPath('status', 'validated');
        $this->assertDatabaseHas('inventory_movements', ['type' => 'adjustment_in', 'quantity' => 1]);
        $this->assertDatabaseHas('inventory_stock_levels', ['product_id' => $product, 'physical_qty' => 12, 'reserved_qty' => 6]);
    }

    public function test_validation_is_atomic_when_a_second_line_is_rejected(): void
    {
        [, $warehouse, $first, $unit] = $this->prepare();
        $second = $this->createCatalogProduct($unit, ['sku' => 'CAH-0002']);
        $items = [$first, $second];
        sort($items);
        $this->receive($warehouse, $items[0], '10', 'atomic-first');
        $this->receive($warehouse, $items[1], '10', 'atomic-second');
        $id = $this->postJson(self::API.'adjustments', ['warehouse_id' => $warehouse, 'reason' => 'Contrôle'])
            ->assertCreated()->json('id');
        $url = self::API.'adjustments/'.$id;
        $this->postJson($url.'/lines', ['product_id' => $items[0], 'counted_qty' => '11'])->assertCreated();
        $this->postJson($url.'/lines', ['product_id' => $items[1], 'counted_qty' => '7'])->assertCreated();
        $this->postJson($url.'/validate')->assertUnprocessable()->assertJsonPath('code', 'inventory.loss_reason_required');
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->assertDatabaseHas('inventory_stock_levels', ['product_id' => $items[0], 'physical_qty' => 10]);
        $this->assertDatabaseHas('inventory_adjustment_lines', ['adjustment_id' => $id, 'product_id' => $items[0], 'movement_id' => null]);
    }

    public function test_csv_counts_import_into_draft_only_and_export_filtered_stock(): void
    {
        [$org, $warehouse, $product, $unit] = $this->prepare();
        $other = $this->createCatalogProduct($unit, ['sku' => 'CAH-0002', 'name' => '=Test']);
        $this->receive($warehouse, $product, '10', 'csv-count-initial');
        $this->receive($warehouse, $other, '5', 'csv-other');
        $id = $this->postJson(self::API.'adjustments', ['warehouse_id' => $warehouse, 'reason' => 'Comptage CSV'])
            ->assertCreated()->json('id');
        $page = self::WEB.'inventaires/'.$id;
        $this->get($page)->assertOk()->assertSee('Importer les comptages CSV');
        $template = $this->get(self::WEB.'inventaires/modele-csv')->assertOk()->assertDownload('modele-comptages.csv');
        $this->assertSame("\xEF\xBB\xBFsku;counted_qty;reason\r\n", $template->streamedContent());
        $file = "\xEF\xBB\xBFsku;counted_qty;reason\r\nCAH-0001;7;\"Casse; en rayon\"\r\n";
        for ($i = 0; $i < 2; $i++) {
            $this->post($page.'/importer', ['csv' => UploadedFile::fake()->createWithContent('stock.csv', $file)])
                ->assertRedirect($page)->assertSessionHasNoErrors();
        }
        $this->get($page)->assertOk()->assertSee('Casse; en rayon');
        $this->assertDatabaseCount('inventory_adjustment_lines', 1);
        $this->assertDatabaseCount('inventory_movements', 2);
        $this->assertDatabaseHas('inventory_stock_levels', ['product_id' => $product, 'physical_qty' => 10]);
        $this->post($page.'/valider')->assertRedirect($page)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('inventory_stock_levels', ['product_id' => $product, 'physical_qty' => 7]);
        $this->assertDatabaseHas('inventory_movements', ['type' => 'adjustment_out', 'reason' => 'Casse; en rayon']);
        $this->post($page.'/importer', [])->assertConflict();
        $this->loginWithPermissions($org, ['inventory.stock.read']);
        $this->get(self::WEB.'niveaux')->assertOk()->assertSee('Exporter les stocks CSV');
        $export = $this->get(self::WEB.'niveaux/exporter?q=CAH-0002&page=2')->assertDownload('stocks.csv')->streamedContent();
        $this->assertStringContainsString("CAH-0002;'=Test;", $export);
        $this->assertStringNotContainsString('CAH-0001', $export);
        $this->post($page.'/importer', [])->assertForbidden();
        $this->get(self::WEB.'inventaires/modele-csv')->assertForbidden();
        $this->loginWithPermissions($org, ['inventory.adjustment.create']);
        $this->get(self::WEB.'niveaux/exporter')->assertForbidden();
    }

    public function test_csv_counts_reject_partial_writes_bad_csv_and_other_organizations(): void
    {
        [, $warehouse] = $this->prepare();
        $id = $this->postJson(self::API.'adjustments', ['warehouse_id' => $warehouse, 'reason' => 'Comptage CSV'])
            ->assertCreated()->json('id');
        $page = self::WEB.'inventaires/'.$id;
        foreach (["CAH-0001;2;test\nINCONNU;1;test", "CAH-0001;2;test\nCAH-0001;3;test", 'CAH-0001;2;"guillemet ouvert', 'CAH-0001;-2;test'] as $data) {
            $file = UploadedFile::fake()->createWithContent('stock.csv', "sku;counted_qty;reason\n".$data);
            $this->post($page.'/importer', ['csv' => $file])->assertRedirect($page)->assertSessionHasErrors('csv');
            $this->assertDatabaseCount('inventory_adjustment_lines', 0);
        }
        $this->loginWithPermissions($this->createOrganization(), self::ALL);
        $this->post($page.'/importer', [])->assertNotFound();
    }

    private function receive(string $warehouse, string $product, string $quantity, string $key): void
    {
        $this->postJson(self::API.'movements', [
            'type' => 'receipt', 'warehouse_id' => $warehouse, 'product_id' => $product,
            'quantity' => $quantity, 'reason' => 'Arrivage',
        ], ['Idempotency-Key' => $key])->assertCreated();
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
