<?php

declare(strict_types=1);

namespace Afree\Partners\Tests\Feature\Partner;

use Afree\Inventory\Tests\Support\InventoryTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class PartnerHistoryTest extends TestCase
{
    use InventoryTestHelpers;
    use RefreshDatabase;

    public function test_history_respects_role_permissions_and_organization_and_distinguishes_unavailable_from_empty(): void
    {
        $this->withoutVite();
        $org = $this->createOrganization();
        $other = $this->createOrganization();
        foreach (['afree_partners', 'afree_sales', 'afree_billing', 'afree_purchases'] as $module) {
            $this->setModuleState($org, $module, 'active');
        }
        DB::table('base_permissions')->insertOrIgnore([['code' => 'partners.customer.read'], ['code' => 'partners.supplier.read']]);
        $partner = (string) Str::uuid();
        DB::table('partners_partners')->insert([
            'id' => $partner, 'organization_id' => $org, 'reference' => 'PAR-HISTORIQUE', 'name' => 'Clinique Test',
            'kind' => 'company', 'is_customer' => true, 'is_supplier' => true, 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $rows = [];
        foreach ([$org => 'CMD-LOCAL', $other => 'CMD-AUTRE-ORGANISATION'] as $tenant => $number) {
            $id = (string) Str::uuid();
            $rows[] = [
                'id' => $id, 'organization_id' => $tenant, 'number' => $number, 'customer_id' => $partner,
                'customer_name' => 'Clinique Test', 'status' => 'draft', 'currency' => 'XAF', 'subtotal' => 50000,
                'tax_total' => 0, 'total' => 50000, 'created_at' => now(), 'updated_at' => now(),
            ];
        }
        DB::table('sales_orders')->insert($rows);

        $card = route('partners.show', $partner);
        $partnerRights = ['afree.modules.afree_partners.read', 'partners.customer.read'];
        $this->loginWithPermissions($org, [
            ...$partnerRights, 'afree.modules.afree_sales.read', 'afree.modules.afree_billing.read',
            'sales.order.read', 'billing.invoice.read',
        ]);
        $this->get($card)->assertOk()
            ->assertSee('CMD-LOCAL')->assertDontSee('CMD-AUTRE-ORGANISATION')
            ->assertSee('Aucune opération enregistrée.')
            ->assertDontSee('Commandes à ce fournisseur');

        $this->loginWithPermissions($org, [...$partnerRights, 'afree.modules.afree_sales.read']);
        $this->get($card)->assertOk()
            ->assertSee('Historique indisponible')->assertDontSee('CMD-LOCAL')
            ->assertDontSee('Aucune opération enregistrée.');

        $this->loginWithPermissions($org, [
            ...$partnerRights, 'afree.modules.afree_sales.read', 'sales.order.read',
        ]);
        $this->setModuleState($org, 'afree_sales', 'available');
        $this->get($card)->assertOk()->assertSee('Historique indisponible')->assertDontSee('CMD-LOCAL');

        $this->loginWithPermissions($org, [
            'afree.modules.afree_partners.read', 'partners.supplier.read',
            'afree.modules.afree_purchases.read', 'purchase.order.read',
        ]);
        $this->get($card)->assertOk()->assertSee('Commandes à ce fournisseur')
            ->assertSee('Aucune opération enregistrée.')->assertDontSee('Factures de ce client');
    }
}
