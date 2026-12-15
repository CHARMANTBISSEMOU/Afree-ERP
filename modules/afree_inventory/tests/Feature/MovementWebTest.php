<?php

declare(strict_types=1);

namespace Afree\Inventory\Tests\Feature;

use Afree\Inventory\Tests\Support\InventoryTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Écrans web : sortie, transfert et historique des mouvements. */
final class MovementWebTest extends TestCase
{
    use RefreshDatabase;
    use InventoryTestHelpers;

    private const WEB = '/espace/afree_inventory/';

    public function test_issue_transfer_and_history_screens(): void
    {
        $org = $this->createOrganization();
        $this->loginWithPermissions($org, ['inventory.stock.read', 'inventory.movement.create']);
        $product = $this->createCatalogProduct($this->createCatalogUnit(), ['sku' => 'CAH-0001', 'name' => 'Cahier 100 pages']);
        $a = $this->warehouse($org, 'A');
        $b = $this->warehouse($org, 'B');

        // Les écrans s'affichent.
        $this->get(self::WEB.'sorties/nouvelle')->assertOk()->assertSee('Enregistrer une sortie');
        $this->get(self::WEB.'transferts/nouveau')->assertOk()->assertSee('Transférer entre entrepôts');

        // Une entrée de 10 dans A pour avoir du stock.
        $this->post(self::WEB.'entrees', $this->form($product, $a, '10'))->assertRedirect();
        $this->assertSame(10.0, $this->physical($org, $product, $a));

        // Sortie de 3 : acceptée ; renvoyer le même formulaire ne retire rien une 2e fois.
        $issue = $this->form($product, $a, '3', ['reason' => 'Casse', 'source_reference' => 'BS-1']);
        $this->post(self::WEB.'sorties', $issue)->assertRedirect()->assertSessionHasNoErrors();
        $this->post(self::WEB.'sorties', $issue)->assertRedirect();
        $this->assertSame(7.0, $this->physical($org, $product, $a));

        // Sortie trop grande : refusée avec un message, le stock ne bouge pas.
        $this->from(self::WEB.'sorties/nouvelle')
            ->post(self::WEB.'sorties', $this->form($product, $a, '50'))
            ->assertRedirect(self::WEB.'sorties/nouvelle')
            ->assertSessionHasErrors('quantity');
        $this->assertSame(7.0, $this->physical($org, $product, $a));

        // Transfert vers le même entrepôt : refusé.
        $this->post(self::WEB.'transferts', $this->form($product, $a, '2', ['to_warehouse_id' => $a]))
            ->assertSessionHasErrors('to_warehouse_id');

        // Transfert de 2 de A vers B : A = 5, B = 2, deux mouvements liés.
        $this->post(self::WEB.'transferts', $this->form($product, $a, '2', ['to_warehouse_id' => $b, 'reason' => 'Rééquilibrage']))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(5.0, $this->physical($org, $product, $a));
        $this->assertSame(2.0, $this->physical($org, $product, $b));
        $this->assertSame(1, DB::table('inventory_movements')->where('type', 'transfer_out')->count());
        $this->assertSame(1, DB::table('inventory_movements')->where('type', 'transfer_in')->count());

        // Historique : tous les mouvements, puis filtré par type.
        $this->get(self::WEB.'mouvements')->assertOk()
            ->assertSee('CAH-0001 · Cahier 100 pages')
            ->assertSee('Casse')->assertSee('Rééquilibrage')->assertSee('BS-1')->assertSee('−3')->assertSee('+2');
        $this->get(self::WEB.'mouvements?type=issue')->assertOk()
            ->assertSee('Casse')->assertDontSee('Rééquilibrage');
        $this->get(self::WEB.'mouvements?type=nimporte')->assertSessionHasErrors('type');
    }

    public function test_screens_respect_permissions_and_organization(): void
    {
        $org = $this->createOrganization();
        $this->loginWithPermissions($org, ['inventory.stock.read']);
        $product = $this->createCatalogProduct($this->createCatalogUnit());
        $a = $this->warehouse($org, 'A');

        // Lecture seule : historique oui, saisie non.
        $this->get(self::WEB.'mouvements')->assertOk();
        $this->get(self::WEB.'sorties/nouvelle')->assertForbidden();
        $this->get(self::WEB.'transferts/nouveau')->assertForbidden();
        $this->post(self::WEB.'sorties', $this->form($product, $a, '1'))->assertForbidden();

        // Un mouvement d'une autre organisation n'apparaît pas.
        $other = $this->createOrganization();
        DB::table('inventory_movements')->insert([
            'id' => (string) Str::uuid(), 'organization_id' => $other, 'product_id' => (string) Str::uuid(),
            'warehouse_id' => (string) Str::uuid(), 'type' => 'receipt', 'quantity' => 1, 'reason' => 'Secret autre organisation',
            'status' => 'validated', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->get(self::WEB.'mouvements')->assertOk()->assertDontSee('Secret autre organisation');
    }

    public function test_read_only_account_does_not_see_entry_actions(): void
    {
        $org = $this->createOrganization();
        $reader = $this->loginWithPermissions($org, ['inventory.stock.read']);
        $this->warehouse($org, 'A');

        // Onglets Stocks : pas d'Entrée, Sortie, Transfert ni Réservations ; pas de bouton « Nouveau transfert ».
        foreach (['niveaux', 'mouvements', 'alertes'] as $page) {
            $this->get(self::WEB.$page)->assertOk()
                ->assertDontSee(self::WEB.'entrees/nouvelle', false)
                ->assertDontSee(self::WEB.'sorties/nouvelle', false)
                ->assertDontSee(self::WEB.'transferts/nouveau', false)
                ->assertDontSee(self::WEB.'reservations', false)
                ->assertSee(self::WEB.'mouvements', false);
        }
        $this->get(self::WEB.'mouvements')->assertDontSee('Nouveau transfert');

        // Menu principal : les entrées de saisie sont filtrées par permission.
        $menu = array_map(
            static fn ($item): string => $item->id,
            $this->app->make(\Afree\Base\Ui\UiExtensionRegistry::class)->menusFor($reader->id, $org, ['afree_inventory'])
        );
        $this->assertContains('inventory.stock', $menu);
        $this->assertContains('inventory.alerts', $menu);
        $this->assertNotContains('inventory.receipt', $menu);
        $this->assertNotContains('inventory.issue', $menu);
        $this->assertNotContains('inventory.transfer', $menu);
    }

    public function test_account_with_movement_permission_sees_entry_actions(): void
    {
        $org = $this->createOrganization();
        $this->loginWithPermissions($org, ['inventory.stock.read', 'inventory.movement.create']);
        $this->warehouse($org, 'A');

        $this->get(self::WEB.'mouvements')->assertOk()
            ->assertSee(self::WEB.'entrees/nouvelle', false)
            ->assertSee(self::WEB.'sorties/nouvelle', false)
            ->assertSee(self::WEB.'transferts/nouveau', false)
            ->assertSee('Nouveau transfert');
    }

    private function warehouse(string $org, string $code): string
    {
        $id = (string) Str::uuid();
        DB::table('inventory_warehouses')->insert([
            'id' => $id, 'organization_id' => $org, 'code' => $code, 'name' => 'Magasin '.$code, 'status' => 'active',
        ]);

        return $id;
    }

    private function form(string $product, string $warehouse, string $quantity, array $extra = []): array
    {
        return $extra + [
            'product_id' => $product,
            'warehouse_id' => $warehouse,
            'quantity' => $quantity,
            'reason' => 'Test',
            'idempotency_key' => (string) Str::uuid(),
        ];
    }

    private function physical(string $org, string $product, string $warehouse): float
    {
        return (float) DB::table('inventory_stock_levels')
            ->where('organization_id', $org)->where('product_id', $product)->where('warehouse_id', $warehouse)
            ->value('physical_qty');
    }
}
