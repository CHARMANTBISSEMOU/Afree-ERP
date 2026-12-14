<?php

declare(strict_types=1);

namespace Afree\Purchase\Tests\Support;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Purchase\Application\Ports\StockReceiver;
use Afree\Purchase\Tests\Doubles\FakeStockReceiver;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

trait PurchaseTestHelpers
{
    protected function createOrganization(bool $activatePurchase = true): string
    {
        $orgId = (string) Str::uuid();
        DB::table('base_organizations')->insert([
            'id' => $orgId,
            'key' => $orgId,
        ]);

        $this->setModuleState($orgId, 'afree_partners', 'active');
        $this->setModuleState($orgId, 'afree_catalog', 'active');

        if ($activatePurchase) {
            $this->setModuleState($orgId, 'afree_purchase', 'active');
        }

        return $orgId;
    }

    protected function setModuleState(string $organizationId, string $moduleId, string $state): void
    {
        DB::table('base_module_installations')->upsert(
            [[
                'organization_id' => $organizationId,
                'module_id' => $moduleId,
                'state' => $state,
                'manifest' => '{}',
                'created_at' => now(),
                'updated_at' => now(),
            ]],
            ['organization_id', 'module_id'],
            ['state', 'updated_at']
        );
    }

    /** @param list<string> $permissions */
    protected function createUserWithPermissions(
        string $organizationId,
        array $permissions,
        bool $includeModuleRead = true,
        ?string $roleCode = null,
    ): User {
        $user = User::factory()->create();
        $membershipId = DB::table('base_memberships')->insertGetId([
            'organization_id' => $organizationId,
            'user_id' => $user->id,
        ]);

        $resolvedRoleCode = $roleCode ?? 'pur_role_'.Str::lower(Str::random(10));
        DB::table('base_roles')->insertOrIgnore(['code' => $resolvedRoleCode]);
        $roleId = DB::table('base_roles')->where('code', $resolvedRoleCode)->value('id');
        DB::table('base_membership_roles')->insert([
            'membership_id' => $membershipId,
            'role_id' => $roleId,
        ]);

        $codes = $permissions;
        if ($includeModuleRead) {
            $codes[] = ModuleLifecycle::permission('afree_purchase');
        }
        $codes = array_values(array_unique($codes));

        foreach ($codes as $code) {
            DB::table('base_permissions')->insertOrIgnore(['code' => $code]);
            $permissionId = DB::table('base_permissions')->where('code', $code)->value('id');
            DB::table('base_role_permissions')->insertOrIgnore([
                'role_id' => $roleId,
                'permission_id' => $permissionId,
            ]);
        }

        return $user;
    }

    /** @param list<string> $permissions */
    protected function actingAsWithPermissions(string $organizationId, array $permissions, bool $includeNeighbors = false): User
    {
        $all = $permissions;
        if ($includeNeighbors) {
            $all = array_merge($all, [
                ModuleLifecycle::permission('afree_partners'),
                'partners.supplier.read',
                'partners.supplier.create',
                ModuleLifecycle::permission('afree_catalog'),
                'catalog.product.read',
                'catalog.product.create',
                'catalog.unit.manage',
            ]);
        }

        $user = $this->createUserWithPermissions($organizationId, $all);
        $this->actingAs($user)->withSession(['organization_id' => $organizationId]);

        return $user;
    }

    protected function createSupplier(string $organizationId, string $name = 'Fournisseur Papier'): string
    {
        $user = $this->createUserWithPermissions($organizationId, [
            ModuleLifecycle::permission('afree_partners'),
            'partners.supplier.read',
            'partners.supplier.create',
        ]);

        $this->actingAs($user)->withSession(['organization_id' => $organizationId]);

        return (string) $this->postJson('/espace/afree_partners/fournisseurs', [
            'kind' => 'company',
            'name' => $name,
            'is_customer' => false,
            'is_supplier' => true,
        ])->assertCreated()->json('data.id');
    }

    protected function createProduct(string $organizationId, string $sku = 'PAP-001', string $price = '10000'): string
    {
        $user = $this->createUserWithPermissions($organizationId, [
            ModuleLifecycle::permission('afree_catalog'),
            'catalog.product.read',
            'catalog.product.create',
            'catalog.price.update',
            'catalog.unit.manage',
        ]);

        $this->actingAs($user)->withSession(['organization_id' => $organizationId]);

        $unitId = (string) $this->postJson('/api/v1/catalog/units', [
            'code' => 'UN-'.strtoupper(Str::random(4)),
            'name' => 'Unité test',
        ])->assertCreated()->json('id');

        return (string) $this->postJson('/api/v1/catalog/products', [
            'sku' => $sku,
            'name' => 'Article '.$sku,
            'type' => 'stockable',
            'unit_id' => $unitId,
            'standard_price' => $price,
            'currency' => 'XAF',
        ])->assertCreated()->json('id');
    }

    protected function bindFakeStockReceiver(): FakeStockReceiver
    {
        $fake = new FakeStockReceiver;
        $this->app->instance(StockReceiver::class, $fake);

        return $fake;
    }
}
