<?php

declare(strict_types=1);

namespace Afree\Hr\Tests\Feature;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Hr\Application\Attendance\EmployeeLookup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class AttendanceApiTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Faux service du bloc M1 : liens compte -> dossier et dossiers connus.
     *
     * @param  array<string, string>  $links  clé "userId|organizationId" => employeeId
     * @param  list<string>  $known  entrées "employeeId|organizationId"
     */
    private function fakeLookup(array $links, array $known = []): void
    {
        $this->app->instance(EmployeeLookup::class, new class($links, $known) implements EmployeeLookup
        {
            /** @param array<string, string> $links @param list<string> $known */
            public function __construct(private array $links, private array $known) {}

            public function employeeIdForUser(int $userId, string $organizationId): ?string
            {
                return $this->links[$userId.'|'.$organizationId] ?? null;
            }

            public function existsInOrganization(string $employeeId, string $organizationId): bool
            {
                return in_array($employeeId.'|'.$organizationId, $this->known, true);
            }
        });
    }

    private function organization(): string
    {
        $id = (string) Str::uuid();
        DB::table('base_organizations')->insert(['id' => $id, 'key' => (string) Str::uuid()]);
        DB::table('base_module_installations')->upsert(
            [['organization_id' => $id, 'module_id' => 'afree_hr', 'state' => 'active', 'manifest' => '{}', 'created_at' => now(), 'updated_at' => now()]],
            ['organization_id', 'module_id'],
            ['state', 'updated_at'],
        );

        return $id;
    }

    /** @param list<string> $permissions */
    private function memberWith(string $organizationId, array $permissions = []): User
    {
        $user = User::factory()->create();
        $membership = DB::table('base_memberships')->insertGetId(['user_id' => $user->id, 'organization_id' => $organizationId]);
        $role = DB::table('base_roles')->insertGetId(['code' => 'role_'.Str::lower(Str::random(10))]);
        DB::table('base_membership_roles')->insert(['membership_id' => $membership, 'role_id' => $role]);
        $permissions[] = ModuleLifecycle::permission('afree_hr');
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

    /** Membre dont le compte est lié à un dossier RH. @return array{0: User, 1: string} */
    private function linkedMember(string $org, array $permissions = []): array
    {
        $user = $this->memberWith($org, $permissions);
        $employee = (string) Str::uuid();
        $this->fakeLookup([$user->id.'|'.$org => $employee], [$employee.'|'.$org]);

        return [$user, $employee];
    }

    public function test_a_linked_account_checks_in_and_out_for_itself(): void
    {
        $org = $this->organization();
        [$user, $employee] = $this->linkedMember($org, ['hr.attendance.write']);
        $this->actAs($user, $org);

        $this->postJson('/api/v1/hr/attendance/check-in')
            ->assertCreated()
            ->assertJsonPath('data.status', 'open')
            ->assertJsonPath('data.employee_id', $employee);

        $this->postJson('/api/v1/hr/attendance/check-out')
            ->assertOk()
            ->assertJsonPath('data.status', 'closed');
    }

    public function test_real_linked_employee_checks_in_sees_current_state_and_checks_out(): void
    {
        $org = $this->organization();
        $user = $this->memberWith($org, ['hr.attendance.read', 'hr.attendance.write']);
        $employee = \Afree\Hr\Infrastructure\Models\Employee::factory()->create([
            'organization_id' => $org,
            'user_id' => $user->id,
        ]);
        $this->actAs($user, $org);

        $this->getJson('/api/v1/hr/attendance/today')->assertOk()->assertJsonPath('data.state', 'none');
        $this->postJson('/api/v1/hr/attendance/check-in')->assertCreated()->assertJsonPath('data.employee_id', $employee->id);
        $this->getJson('/api/v1/hr/attendance/today')->assertOk()->assertJsonPath('data.state', 'open');
        $this->postJson('/api/v1/hr/attendance/check-out')->assertOk()->assertJsonPath('data.status', 'closed');
        $this->getJson('/api/v1/hr/attendance/today')->assertOk()->assertJsonPath('data.state', 'closed');
    }

    public function test_an_account_without_employee_record_is_refused(): void
    {
        $org = $this->organization();
        $this->actAs($this->memberWith($org, ['hr.attendance.write']), $org);

        $this->postJson('/api/v1/hr/attendance/check-in')
            ->assertForbidden()
            ->assertJsonPath('code', 'hr.attendance.no_employee');
        $this->assertSame(0, DB::table('hr_attendance_records')->count());
    }

    public function test_second_check_in_returns_409_with_the_error_code(): void
    {
        $org = $this->organization();
        [$user] = $this->linkedMember($org, ['hr.attendance.write']);
        $this->actAs($user, $org);
        $this->postJson('/api/v1/hr/attendance/check-in')->assertCreated();

        $this->postJson('/api/v1/hr/attendance/check-in')
            ->assertStatus(409)
            ->assertJsonPath('code', 'hr.attendance.already_checked_in');
    }

    public function test_check_out_without_check_in_returns_409(): void
    {
        $org = $this->organization();
        [$user] = $this->linkedMember($org, ['hr.attendance.write']);
        $this->actAs($user, $org);

        $this->postJson('/api/v1/hr/attendance/check-out')
            ->assertStatus(409)
            ->assertJsonPath('code', 'hr.attendance.not_checked_in');
    }

    public function test_clocking_for_someone_else_requires_the_correct_permission(): void
    {
        $org = $this->organization();
        $other = (string) Str::uuid();
        $this->fakeLookup([], [$other.'|'.$org]);
        $this->actAs($this->memberWith($org, ['hr.attendance.write']), $org);

        $this->postJson('/api/v1/hr/attendance/check-in', ['employee_id' => $other])->assertForbidden();
        $this->assertSame(0, DB::table('hr_attendance_records')->count());
    }

    public function test_an_administrator_can_clock_in_an_existing_employee(): void
    {
        $org = $this->organization();
        $other = (string) Str::uuid();
        $this->fakeLookup([], [$other.'|'.$org]);
        $this->actAs($this->memberWith($org, ['hr.attendance.write', 'hr.attendance.correct']), $org);

        $this->postJson('/api/v1/hr/attendance/check-in', ['employee_id' => $other])
            ->assertCreated()
            ->assertJsonPath('data.employee_id', $other);
    }

    public function test_an_administrator_cannot_clock_in_an_employee_of_another_organization(): void
    {
        $org = $this->organization();
        $foreignOrg = $this->organization();
        $foreign = (string) Str::uuid();
        $this->fakeLookup([], [$foreign.'|'.$foreignOrg]);
        $this->actAs($this->memberWith($org, ['hr.attendance.write', 'hr.attendance.correct']), $org);

        $this->postJson('/api/v1/hr/attendance/check-in', ['employee_id' => $foreign])
            ->assertNotFound()
            ->assertJsonPath('code', 'hr.attendance.unknown_employee');
        $this->assertSame(0, DB::table('hr_attendance_records')->count());
    }

    public function test_employee_id_must_be_a_uuid(): void
    {
        $org = $this->organization();
        $this->fakeLookup([]);
        $this->actAs($this->memberWith($org, ['hr.attendance.correct']), $org);

        $this->postJson('/api/v1/hr/attendance/check-in', ['employee_id' => 'EMP-001'])->assertUnprocessable();
    }

    public function test_declared_but_unassigned_write_permission_is_refused(): void
    {
        $org = $this->organization();
        DB::table('base_permissions')->insertOrIgnore(['code' => 'hr.attendance.write']);
        [$user] = $this->linkedMember($org);
        $this->actAs($user, $org);

        $this->postJson('/api/v1/hr/attendance/check-in')->assertForbidden();
    }

    public function test_assigned_write_permission_is_accepted(): void
    {
        $org = $this->organization();
        [$user] = $this->linkedMember($org, ['hr.attendance.write']);
        $this->actAs($user, $org);

        $this->postJson('/api/v1/hr/attendance/check-in')->assertCreated();
    }

    public function test_anonymous_request_is_refused(): void
    {
        $this->postJson('/api/v1/hr/attendance/check-in')->assertUnauthorized();
    }

    public function test_the_same_employee_id_in_two_organizations_is_independent(): void
    {
        $orgA = $this->organization();
        $orgB = $this->organization();
        $employee = (string) Str::uuid();
        $userA = $this->memberWith($orgA, ['hr.attendance.write']);
        $userB = $this->memberWith($orgB, ['hr.attendance.write']);
        $this->fakeLookup(
            [$userA->id.'|'.$orgA => $employee, $userB->id.'|'.$orgB => $employee],
            [$employee.'|'.$orgA, $employee.'|'.$orgB],
        );

        $this->actAs($userA, $orgA)->postJson('/api/v1/hr/attendance/check-in')->assertCreated();
        $this->actAs($userB, $orgB)->postJson('/api/v1/hr/attendance/check-in')->assertCreated();
    }
}
