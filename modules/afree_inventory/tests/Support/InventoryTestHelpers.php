<?php

declare(strict_types=1);

namespace Afree\Inventory\Tests\Support;

use Afree\Base\Modules\ModuleLifecycle;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

trait InventoryTestHelpers
{
    protected function createOrganization(bool $activateCatalog = true, bool $activateInventory = true): string
    {
        $orgId = (string) Str::uuid();
        DB::table('base_organizations')->insert([
            'id' => $orgId,
            'key' => $orgId,
        ]);

        if ($activateCatalog) {
            $this->setModuleState($orgId, 'afree_catalog', 'active');
        }
        if ($activateInventory) {
            $this->setModuleState($orgId, 'afree_inventory', 'active');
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
    protected function loginWithPermissions(string $organizationId, array $permissions, bool $includeCatalog = true): User
    {
        $user = User::factory()->create();
        $membership = DB::table('base_memberships')->insertGetId([
            'organization_id' => $organizationId,
            'user_id' => $user->id,
        ]);

        $roleCode = 'inv_test_'.Str::lower(Str::random(10));
        $roleId = DB::table('base_roles')->insertGetId(['code' => $roleCode]);
        DB::table('base_membership_roles')->insert([
            'membership_id' => $membership,
            'role_id' => $roleId,
        ]);

        $allCodes = array_unique([
            'afree.home.read',
            ModuleLifecycle::permission('afree_inventory'),
            ...($includeCatalog ? [
                ModuleLifecycle::permission('afree_catalog'),
                'catalog.product.read',
                'catalog.product.create',
                'catalog.product.archive',
                'catalog.price.update',
                'catalog.unit.manage',
            ] : []),
            ...$permissions,
        ]);

        foreach ($allCodes as $code) {
            DB::table('base_permissions')->insertOrIgnore(['code' => $code]);
            $permissionId = DB::table('base_permissions')->where('code', $code)->value('id');
            DB::table('base_role_permissions')->insertOrIgnore([
                'role_id' => $roleId,
                'permission_id' => $permissionId,
            ]);
        }

        $this->actingAs($user)->withSession(['organization_id' => $organizationId]);

        return $user;
    }

    protected function createCatalogUnit(string $code = 'PC', string $name = 'Pièce'): string
    {
        return (string) $this->postJson('/api/v1/catalog/units', [
            'code' => $code,
            'name' => $name,
        ])->assertCreated()->json('id');
    }

    /** @param array<string, mixed> $overrides */
    protected function createCatalogProduct(string $unitId, array $overrides = []): string
    {
        return (string) $this->postJson('/api/v1/catalog/products', $overrides + [
            'sku' => 'ART-'.strtoupper(Str::random(5)),
            'name' => 'Cahier test',
            'type' => 'stockable',
            'unit_id' => $unitId,
            'standard_price' => '1000',
            'currency' => 'XAF',
        ])->assertCreated()->json('id');
    }
}
