<?php

declare(strict_types=1);

namespace Afree\Sales\Tests\Feature;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Base\Security\RequireActiveOrganization;
use Afree\Sales\Security\EnsureSalesActive;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

final class AccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_module_inactif_puis_droit_requis(): void
    {
        Route::middleware(['web', 'auth', RequireActiveOrganization::class, EnsureSalesActive::class])
            ->get('_probe/sales', fn () => 'ok');
        $org = (string) Str::uuid();
        DB::table('base_organizations')->insert(['id' => $org, 'key' => (string) Str::uuid()]);
        $user = User::factory()->create();
        $membership = DB::table('base_memberships')->insertGetId(['user_id' => $user->id, 'organization_id' => $org]);
        $this->actingAs($user)->withSession(['organization_id' => $org]);

        $this->get('_probe/sales')->assertNotFound();

        DB::table('base_module_installations')->insert(['organization_id' => $org, 'module_id' => 'afree_sales', 'state' => 'active', 'manifest' => '{}', 'created_at' => now(), 'updated_at' => now()]);
        $this->get('_probe/sales')->assertForbidden();

        $role = DB::table('base_roles')->insertGetId(['code' => 'vendeur']);
        DB::table('base_membership_roles')->insert(['membership_id' => $membership, 'role_id' => $role]);
        DB::table('base_permissions')->insertOrIgnore(['code' => ModuleLifecycle::permission('afree_sales')]);
        $permission = DB::table('base_permissions')->where('code', ModuleLifecycle::permission('afree_sales'))->value('id');
        DB::table('base_role_permissions')->insert(['role_id' => $role, 'permission_id' => $permission]);
        $this->get('_probe/sales')->assertOk();
    }
}
