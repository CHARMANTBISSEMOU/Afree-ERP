<?php

declare(strict_types=1);

namespace Afree\Crm\Tests\Support;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Crm\Security\CrmGate;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

trait CrmTestHelpers
{
    protected function organization(): string
    {
        $id = (string) Str::uuid();
        DB::table('base_organizations')->insert(['id' => $id, 'key' => $id]);
        foreach (['afree_partners', 'afree_crm'] as $module) {
            DB::table('base_module_installations')->insert([
                'organization_id' => $id,
                'module_id' => $module,
                'state' => 'active',
                'manifest' => '{}',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $id;
    }

    /** @param list<string> $permissions */
    protected function memberWith(string $organizationId, array $permissions): User
    {
        $user = User::factory()->create();
        $membership = DB::table('base_memberships')->insertGetId([
            'organization_id' => $organizationId,
            'user_id' => $user->id,
        ]);
        $role = DB::table('base_roles')->insertGetId(['code' => 'crm_test_'.Str::lower(Str::random(10))]);
        DB::table('base_membership_roles')->insert(['membership_id' => $membership, 'role_id' => $role]);

        foreach (array_unique([
            ModuleLifecycle::permission('afree_crm'),
            ...CrmGate::CODES,
            ...$permissions,
        ]) as $code) {
            DB::table('base_permissions')->insertOrIgnore(['code' => $code]);
            $permissionId = DB::table('base_permissions')->where('code', $code)->value('id');
            if (in_array($code, [ModuleLifecycle::permission('afree_crm'), ...$permissions], true)) {
                DB::table('base_role_permissions')->insertOrIgnore(['role_id' => $role, 'permission_id' => $permissionId]);
            }
        }

        return $user;
    }

    protected function actAs(User $user, string $organizationId): static
    {
        return $this->actingAs($user)->withSession(['organization_id' => $organizationId]);
    }

    /** @return array<string, mixed> */
    protected function leadPayload(array $overrides = []): array
    {
        return array_replace([
            'name' => 'École Les Acacias',
            'contact_name' => 'Julie Nguema',
            'email' => 'julie@acacias.test',
            'phone' => '+237 670 12 34 56',
            'whatsapp_phone' => '+237 670 12 34 56',
            'need' => 'Demande de renseignements pour des cahiers.',
            'source' => 'Recommandation',
            'status' => 'new',
        ], $overrides);
    }
}
