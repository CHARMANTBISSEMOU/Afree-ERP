<?php

declare(strict_types=1);

namespace Tests\Feature;

use Afree\Base\Modules\ModuleLifecycle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class SynchronizedModulePermissionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_module_permission_sync_preserves_narrow_customer_and_prospect_access(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Ce scénario doit être exécuté sur PostgreSQL.');
        }

        $organizationId = (string) Str::uuid();
        DB::table('base_organizations')->insert(['id' => $organizationId, 'key' => $organizationId]);
        foreach (['afree_partners', 'afree_crm'] as $moduleId) {
            DB::table('base_module_installations')->insert([
                'organization_id' => $organizationId,
                'module_id' => $moduleId,
                'state' => 'active',
                'manifest' => '{}',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $reader = $this->memberWithPermissions($organizationId, 'customer_and_prospect_reader', [
            ModuleLifecycle::permission('afree_partners'),
            ModuleLifecycle::permission('afree_crm'),
            'crm.lead.read',
        ]);
        $denied = $this->memberWithPermissions($organizationId, 'no_customer_access', [
            ModuleLifecycle::permission('afree_partners'),
        ]);

        // This role already had CRM prospect read before the new partner codes were synchronized.
        $this->artisan('afree:modules:permissions')->assertSuccessful();
        $this->grantPermission($reader, 'partners.customer.read');
        $this->assertDatabaseHas('base_role_permissions', [
            'role_id' => DB::table('base_membership_roles')->where('membership_id', DB::table('base_memberships')->where('user_id', $reader->id)->value('id'))->value('role_id'),
            'permission_id' => DB::table('base_permissions')->where('code', 'crm.lead.read')->value('id'),
        ]);

        $this->actingAs($reader)->withSession(['organization_id' => $organizationId])
            ->get('/espace/afree_partners/clients')->assertOk();
        $this->get('/espace/afree_partners/fournisseurs')->assertForbidden();
        $this->get('/espace/afree_crm/prospects')->assertOk();

        $this->actingAs($denied)->withSession(['organization_id' => $organizationId])
            ->get('/espace/afree_partners/clients')->assertForbidden();
    }

    /** @param list<string> $permissions */
    private function memberWithPermissions(string $organizationId, string $roleCode, array $permissions): User
    {
        $user = User::factory()->create();
        $membershipId = DB::table('base_memberships')->insertGetId([
            'user_id' => $user->id,
            'organization_id' => $organizationId,
        ]);
        $roleId = DB::table('base_roles')->insertGetId(['code' => $roleCode]);
        DB::table('base_membership_roles')->insert(['membership_id' => $membershipId, 'role_id' => $roleId]);

        foreach ($permissions as $code) {
            DB::table('base_permissions')->insertOrIgnore(['code' => $code]);
            DB::table('base_role_permissions')->insertOrIgnore([
                'role_id' => $roleId,
                'permission_id' => DB::table('base_permissions')->where('code', $code)->value('id'),
            ]);
        }

        return $user;
    }

    private function grantPermission(User $user, string $code): void
    {
        $roleId = DB::table('base_membership_roles as mr')
            ->join('base_memberships as m', 'm.id', '=', 'mr.membership_id')
            ->where('m.user_id', $user->id)
            ->value('mr.role_id');
        $permissionId = DB::table('base_permissions')->where('code', $code)->value('id');
        DB::table('base_role_permissions')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $permissionId]);
    }
}
