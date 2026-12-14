<?php

declare(strict_types=1);

namespace Afree\Hr\Tests\Support;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Hr\HrServiceProvider;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Concepts POO / PHP utilisés :
 * - Trait de test : méthodes d'aide partagées par plusieurs classes de test sans héritage commun.
 *
 * Aides de test pour afree_hr : elles préparent une organisation, l'état du module RH
 * et des utilisateurs membres avec exactement les droits voulus, dans les vraies tables du socle.
 */
trait HrTestHelpers
{
    protected function organization(bool $hrActive = true): string
    {
        $id = (string) Str::uuid();
        DB::table('base_organizations')->insert(['id' => $id, 'key' => (string) Str::uuid()]);

        if ($hrActive) {
            $this->setHrState($id, 'active');
        }

        return $id;
    }

    protected function setHrState(string $organizationId, string $state): void
    {
        DB::table('base_module_installations')->upsert(
            [['organization_id' => $organizationId, 'module_id' => HrServiceProvider::MODULE_ID, 'state' => $state, 'manifest' => '{}', 'created_at' => now(), 'updated_at' => now()]],
            ['organization_id', 'module_id'],
            ['state', 'updated_at'],
        );
    }

    /**
     * Membre de l'organisation avec un rôle propre qui porte exactement ces permissions,
     * en plus de la permission d'accès au module (sauf si $moduleAccess vaut false).
     *
     * @param  list<string>  $permissions
     */
    protected function memberWith(string $organizationId, array $permissions, bool $moduleAccess = true): User
    {
        $user = User::factory()->create();
        $membership = DB::table('base_memberships')->insertGetId(['user_id' => $user->id, 'organization_id' => $organizationId]);
        $role = DB::table('base_roles')->insertGetId(['code' => 'role_'.Str::lower(Str::random(10))]);
        DB::table('base_membership_roles')->insert(['membership_id' => $membership, 'role_id' => $role]);

        if ($moduleAccess) {
            $permissions[] = ModuleLifecycle::permission(HrServiceProvider::MODULE_ID);
        }

        foreach (array_unique($permissions) as $code) {
            DB::table('base_permissions')->insertOrIgnore(['code' => $code]);
            $permissionId = DB::table('base_permissions')->where('code', $code)->value('id');
            DB::table('base_role_permissions')->insertOrIgnore(['role_id' => $role, 'permission_id' => $permissionId]);
        }

        return $user;
    }

    /** Déclare un code sans l'attribuer : désactive le repli pour ce code. */
    protected function declarePermission(string $code): void
    {
        DB::table('base_permissions')->insertOrIgnore(['code' => $code]);
    }
}