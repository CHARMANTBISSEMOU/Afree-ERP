<?php

declare(strict_types=1);

namespace Afree\Reporting\Tests\Support;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Reporting\Security\ReportingGate;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Helpers partagés par les tests du Lot D (organisations, permissions, états de modules).
 */
trait ReportingTestHelpers
{
    /** @param list<string> $activeSources */
    protected function organization(bool $reportingActive = true, array $activeSources = ['afree_sales', 'afree_billing']): string
    {
        $id = (string) Str::uuid();
        DB::table('base_organizations')->insert(['id' => $id, 'key' => (string) Str::uuid()]);

        if ($reportingActive) {
            $this->setModuleState($id, 'afree_reports', 'active');
        }

        foreach ($activeSources as $sourceModule) {
            $this->setModuleState($id, $sourceModule, 'active');
        }

        return $id;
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
            ['state', 'updated_at'],
        );
    }

    /** @param list<string> $permissions */
    protected function memberWith(string $organizationId, array $permissions, bool $moduleAccess = true, string $moduleId = 'afree_reports'): User
    {
        $user = User::factory()->create();
        $membership = DB::table('base_memberships')->insertGetId([
            'user_id' => $user->id,
            'organization_id' => $organizationId,
        ]);
        $role = DB::table('base_roles')->insertGetId([
            'code' => 'role_'.Str::lower(Str::random(10)),
        ]);
        DB::table('base_membership_roles')->insert([
            'membership_id' => $membership,
            'role_id' => $role,
        ]);

        if ($moduleAccess) {
            $permissions[] = ModuleLifecycle::permission($moduleId);
        }

        foreach (array_unique($permissions) as $code) {
            DB::table('base_permissions')->insertOrIgnore(['code' => $code]);
            $permissionId = DB::table('base_permissions')->where('code', $code)->value('id');
            DB::table('base_role_permissions')->insertOrIgnore([
                'role_id' => $role,
                'permission_id' => $permissionId,
            ]);
        }

        return $user;
    }

    protected function declareReportingPermissions(): void
    {
        foreach (ReportingGate::CODES as $code) {
            DB::table('base_permissions')->insertOrIgnore(['code' => $code]);
        }
    }

    protected function actAs(User $user, string $organizationId): static
    {
        return $this->actingAs($user)->withSession(['organization_id' => $organizationId]);
    }
}
