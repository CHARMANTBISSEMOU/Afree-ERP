<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ModulePermissionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_manifest_permissions_are_registered_once_and_granted_to_admin(): void
    {
        $this->artisan('afree:modules:permissions')->assertSuccessful();
        $this->artisan('afree:modules:permissions')->assertSuccessful();

        $admin = DB::table('base_roles')->where('code', 'admin')->value('id');
        foreach (['partners.customer.read', 'org.profil.modifier'] as $code) {
            $this->assertSame(1, DB::table('base_permissions')->where('code', $code)->count());
            $this->assertDatabaseHas('base_role_permissions', [
                'role_id' => $admin,
                'permission_id' => DB::table('base_permissions')->where('code', $code)->value('id'),
            ]);
        }
    }
}
