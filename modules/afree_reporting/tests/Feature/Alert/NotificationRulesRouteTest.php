<?php

declare(strict_types=1);

namespace Afree\Reporting\Tests\Feature\Alert;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class NotificationRulesRouteTest extends TestCase
{
    use RefreshDatabase;

    private const READ = 'reporting.alert.read';

    private const MANAGE = 'reporting.rule.manage';

    private function organization(): string
    {
        $id = (string) Str::uuid();
        DB::table('base_organizations')->insert(['id' => $id, 'key' => (string) Str::uuid()]);

        return $id;
    }

    /**
     * Membre de l'organisation avec un rôle propre qui porte exactement ces permissions.
     *
     * @param  list<string>  $permissions
     */
    private function memberWith(string $organizationId, array $permissions): User
    {
        $user = User::factory()->create();
        $membership = DB::table('base_memberships')->insertGetId(['user_id' => $user->id, 'organization_id' => $organizationId]);
        $role = DB::table('base_roles')->insertGetId(['code' => 'role_'.Str::lower(Str::random(10))]);
        DB::table('base_membership_roles')->insert(['membership_id' => $membership, 'role_id' => $role]);

        foreach (array_unique($permissions) as $code) {
            DB::table('base_permissions')->insertOrIgnore(['code' => $code]);
            $permissionId = DB::table('base_permissions')->where('code', $code)->value('id');
            DB::table('base_role_permissions')->insertOrIgnore(['role_id' => $role, 'permission_id' => $permissionId]);
        }

        return $user;
    }

    private function actAs(User $user, string $organizationId): static
    {
        return $this->actingAs($user)->withSession(['organization_id' => $organizationId]);
    }

    public function test_guest_cannot_read_the_rules(): void
    {
        $this->getJson(route('reporting.rules.index'))->assertUnauthorized();
    }

    public function test_member_without_permission_gets_403(): void
    {
        $org = $this->organization();
        $user = $this->memberWith($org, []);

        $this->actAs($user, $org)->getJson(route('reporting.rules.index'))->assertForbidden();
    }

    public function test_user_who_is_not_member_of_the_organization_gets_403(): void
    {
        $org = $this->organization();
        $otherOrg = $this->organization();
        $user = $this->memberWith($otherOrg, [self::READ]);

        $this->actAs($user, $org)->getJson(route('reporting.rules.index'))->assertForbidden();
    }

    public function test_rules_are_listed_with_defaults(): void
    {
        $org = $this->organization();
        $user = $this->memberWith($org, [self::READ]);

        $this->actAs($user, $org)->getJson(route('reporting.rules.index'))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.code', 'low_stock')
            ->assertJsonPath('data.0.threshold', '10.000')
            ->assertJsonPath('data.0.is_default', true)
            ->assertJsonPath('data.1.code', 'overdue_invoice')
            ->assertJsonPath('data.1.grace_days', 0);
    }

    public function test_reading_permission_is_not_enough_to_update(): void
    {
        $org = $this->organization();
        $user = $this->memberWith($org, [self::READ]);

        $this->actAs($user, $org)->putJson(route('reporting.rules.update', 'low_stock'), ['threshold' => 4])->assertForbidden();
        $this->assertSame(0, DB::table('reporting_alert_rules')->count());
    }

    public function test_threshold_can_be_updated(): void
    {
        $org = $this->organization();
        $user = $this->memberWith($org, [self::READ, self::MANAGE]);

        $this->actAs($user, $org)->putJson(route('reporting.rules.update', 'low_stock'), ['threshold' => 4])
            ->assertOk()
            ->assertJsonPath('data.threshold', '4.000')
            ->assertJsonPath('data.is_default', false);

        $this->actAs($user, $org)->getJson(route('reporting.rules.index'))
            ->assertJsonPath('data.0.threshold', '4.000')
            ->assertJsonPath('data.0.is_default', false);
        $this->assertSame(1, DB::table('reporting_alert_rules')->count());
    }

    public function test_partial_update_keeps_the_other_values(): void
    {
        $org = $this->organization();
        $user = $this->memberWith($org, [self::READ, self::MANAGE]);

        $this->actAs($user, $org)->putJson(route('reporting.rules.update', 'low_stock'), ['threshold' => 4])->assertOk();
        $this->actAs($user, $org)->putJson(route('reporting.rules.update', 'low_stock'), ['is_active' => false])
            ->assertOk()
            ->assertJsonPath('data.threshold', '4.000')
            ->assertJsonPath('data.is_active', false);
    }

    public function test_grace_days_can_be_updated_on_the_overdue_rule(): void
    {
        $org = $this->organization();
        $user = $this->memberWith($org, [self::MANAGE]);

        $this->actAs($user, $org)->putJson(route('reporting.rules.update', 'overdue_invoice'), ['grace_days' => 5])
            ->assertOk()
            ->assertJsonPath('data.grace_days', 5)
            ->assertJsonPath('data.threshold', null);
    }

    public function test_invalid_values_are_rejected(): void
    {
        $org = $this->organization();
        $user = $this->memberWith($org, [self::MANAGE]);

        $this->actAs($user, $org)->putJson(route('reporting.rules.update', 'low_stock'), ['threshold' => -1])->assertStatus(422);
        $this->actAs($user, $org)->putJson(route('reporting.rules.update', 'overdue_invoice'), ['grace_days' => 400])->assertStatus(422);
        $this->actAs($user, $org)->putJson(route('reporting.rules.update', 'low_stock'), ['threshold' => 'abc'])->assertStatus(422);
        $this->assertSame(0, DB::table('reporting_alert_rules')->count());
    }

    public function test_unknown_rule_code_is_not_found(): void
    {
        $org = $this->organization();
        $user = $this->memberWith($org, [self::MANAGE]);

        $this->actAs($user, $org)->putJson('/espace/afree_reporting/notification-rules/unknown_rule', ['threshold' => 4])->assertNotFound();
    }

    public function test_web_threshold_setting_requires_management_permission_and_preserves_other_rules(): void
    {
        $this->withoutVite();
        $org = $this->organization();
        $otherOrg = $this->organization();
        $module = \Afree\Reporting\ReportingServiceProvider::CATALOG_ID;
        $modulePermission = \Afree\Base\Modules\ModuleLifecycle::permission($module);
        DB::table('base_module_installations')->insert([
            'organization_id'=>$org, 'module_id'=>$module, 'state'=>'active', 'manifest'=>'{}',
            'created_at'=>now(), 'updated_at'=>now(),
        ]);
        $reader = $this->memberWith($org, [self::READ, $modulePermission]);
        $manager = $this->memberWith($org, [self::READ, self::MANAGE, $modulePermission]);
        $this->actAs($reader, $org)->get(route('reporting.alerts.index'))->assertOk()->assertDontSee('Enregistrer le seuil');
        $this->post(route('reporting.alerts.stock-threshold'), ['threshold'=>'7,125'])->assertForbidden();
        $this->actAs($manager, $org)->get(route('reporting.alerts.index'))->assertOk()->assertSee('Enregistrer le seuil')->assertSee('10.000');
        $this->putJson(route('reporting.rules.update', 'low_stock'), ['is_active'=>false])->assertOk();
        $this->putJson(route('reporting.rules.update', 'overdue_invoice'), ['grace_days'=>5])->assertOk();
        $this->post(route('reporting.alerts.stock-threshold'), ['threshold'=>'-4'])->assertSessionHasErrors('threshold');
        $this->post(route('reporting.alerts.stock-threshold'), ['threshold'=>'7,125'])->assertRedirect(route('reporting.alerts.index'));
        $this->get(route('reporting.alerts.index'))->assertOk()->assertSee('7.125')->assertSee('Seuil de stock global');
        $this->getJson(route('reporting.rules.index'))
            ->assertJsonPath('data.0.threshold', '7.125')->assertJsonPath('data.0.is_active', false)
            ->assertJsonPath('data.1.grace_days', 5);
        $this->actAs($manager, $otherOrg)->post(route('reporting.alerts.stock-threshold'), ['threshold'=>'8'])->assertForbidden();
        $this->assertDatabaseMissing('reporting_alert_rules', ['organization_id'=>$otherOrg]);
    }

    public function test_settings_of_one_organization_are_invisible_to_another(): void
    {
        $orgA = $this->organization();
        $orgB = $this->organization();
        $userA = $this->memberWith($orgA, [self::READ, self::MANAGE]);
        $userB = $this->memberWith($orgB, [self::READ]);

        $this->actAs($userA, $orgA)->putJson(route('reporting.rules.update', 'low_stock'), ['threshold' => 3])->assertOk();

        $this->actAs($userB, $orgB)->getJson(route('reporting.rules.index'))
            ->assertOk()
            ->assertJsonPath('data.0.threshold', '10.000')
            ->assertJsonPath('data.0.is_default', true);
    }
}
