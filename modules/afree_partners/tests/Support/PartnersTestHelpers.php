<?php

declare(strict_types=1);

namespace Afree\Partners\Tests\Support;

use Afree\Base\Modules\ModuleLifecycle;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Prépare une organisation, un membre et l'état du module, comme le font les tests du socle.
 * Les tests insèrent les vrais codes de permission partners.* (le repli D3 est testé à part).
 *
 * Concepts POO / PHP utilisés :
 * - Trait de test : méthodes d'aide partagées par plusieurs classes de test sans héritage commun.
 * - Type de retour static : renvoie l'objet courant avec son type réel, ce qui permet d'enchaîner $this->actAs(...)->get(...).
 * - Paramètre nommé optionnel (moduleAccess: false) : lisible dans l'appel, sans retenir la position.
 */
trait PartnersTestHelpers
{
    protected function organization(bool $partnersActive = true): string
    {
        $id = (string) Str::uuid();
        DB::table('base_organizations')->insert(['id' => $id, 'key' => (string) Str::uuid()]);
        if ($partnersActive) {
            $this->setPartnersState($id, 'active');
        }

        return $id;
    }

    protected function setPartnersState(string $organizationId, string $state): void
    {
        DB::table('base_module_installations')->upsert(
            [['organization_id' => $organizationId, 'module_id' => 'afree_partners', 'state' => $state, 'manifest' => '{}', 'created_at' => now(), 'updated_at' => now()]],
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
            $permissions[] = ModuleLifecycle::permission('afree_partners');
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

    /** @return list<string> toutes les permissions partners.customer.* et partners.supplier.* */
    protected function allPartnerPermissions(): array
    {
        $codes = [];
        foreach (['customer', 'supplier'] as $role) {
            foreach (['read', 'create', 'update', 'archive'] as $action) {
                $codes[] = 'partners.'.$role.'.'.$action;
            }
        }

        return $codes;
    }

    protected function actAs(User $user, string $organizationId): static
    {
        return $this->actingAs($user)->withSession(['organization_id' => $organizationId]);
    }
}
