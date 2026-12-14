<?php

declare(strict_types=1);

namespace Afree\Hr\Tests\Feature;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Hr\Application\Attendance\AttendanceService;
use Afree\Hr\Application\Attendance\EmployeeLookup;
use App\Models\User;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class AttendanceDayTest extends TestCase
{
    use RefreshDatabase;

    private function at(string $dateTime): DateTimeImmutable
    {
        return new DateTimeImmutable($dateTime, new DateTimeZone('UTC'));
    }

    private function service(): AttendanceService
    {
        return $this->app->make(AttendanceService::class);
    }

    /** @param array<string, string> $links clé "userId|organizationId" => employeeId */
    private function fakeLookup(array $links): void
    {
        $this->app->instance(EmployeeLookup::class, new class($links) implements EmployeeLookup
        {
            /** @param array<string, string> $links */
            public function __construct(private array $links) {}

            public function employeeIdForUser(int $userId, string $organizationId): ?string
            {
                return $this->links[$userId.'|'.$organizationId] ?? null;
            }

            public function existsInOrganization(string $employeeId, string $organizationId): bool
            {
                return false;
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

    public function test_the_work_day_follows_the_local_timezone(): void
    {
        // 23h30 UTC = 00h30 le lendemain à Douala (UTC+1).
        $record = $this->service()->checkIn((string) Str::uuid(), (string) Str::uuid(), $this->at('2026-12-14 23:30:00'));

        $this->assertSame('2026-12-15', $record->work_on->format('Y-m-d'));
    }

    public function test_the_day_lists_only_the_records_of_the_local_day(): void
    {
        $org = (string) Str::uuid();
        $emp = (string) Str::uuid();
        $service = $this->service();
        $service->checkIn($org, $emp, $this->at('2026-12-13 08:00:00'));
        $service->checkOut($org, $emp, $this->at('2026-12-13 17:00:00'));
        $service->checkIn($org, $emp, $this->at('2026-12-14 08:00:00'));
        $service->checkOut($org, $emp, $this->at('2026-12-14 12:00:00'));

        $records = $service->day($org, $emp, $this->at('2026-12-14 13:00:00'));

        $this->assertCount(1, $records);
        $this->assertSame('2026-12-14', $records->first()->work_on->format('Y-m-d'));
    }

    public function test_an_open_record_from_a_previous_day_is_still_listed(): void
    {
        $org = (string) Str::uuid();
        $emp = (string) Str::uuid();
        $this->service()->checkIn($org, $emp, $this->at('2026-12-13 20:00:00'));

        $records = $this->service()->day($org, $emp, $this->at('2026-12-14 09:00:00'));

        $this->assertCount(1, $records);
    }

    public function test_the_day_of_another_employee_is_not_listed(): void
    {
        $org = (string) Str::uuid();
        $this->service()->checkIn($org, (string) Str::uuid(), $this->at('2026-12-14 08:00:00'));

        $records = $this->service()->day($org, (string) Str::uuid(), $this->at('2026-12-14 09:00:00'));

        $this->assertCount(0, $records);
    }

    public function test_today_reports_none_then_open_then_closed(): void
    {
        $org = $this->organization();
        $user = $this->memberWith($org, ['hr.attendance.read', 'hr.attendance.write']);
        $employee = (string) Str::uuid();
        $this->fakeLookup([$user->id.'|'.$org => $employee]);
        $this->actingAs($user)->withSession(['organization_id' => $org]);

        $this->getJson('/api/v1/hr/attendance/today')
            ->assertOk()
            ->assertJsonPath('data.state', 'none')
            ->assertJsonPath('data.timezone', 'Africa/Douala')
            ->assertJsonCount(0, 'data.records');

        $this->postJson('/api/v1/hr/attendance/check-in')->assertCreated();
        $this->getJson('/api/v1/hr/attendance/today')
            ->assertJsonPath('data.state', 'open')
            ->assertJsonCount(1, 'data.records');

        $this->postJson('/api/v1/hr/attendance/check-out')->assertOk();
        $this->getJson('/api/v1/hr/attendance/today')->assertJsonPath('data.state', 'closed');
    }

    public function test_today_is_refused_without_an_employee_record(): void
    {
        $org = $this->organization();
        $this->fakeLookup([]);
        $this->actingAs($this->memberWith($org, ['hr.attendance.read']))->withSession(['organization_id' => $org]);

        $this->getJson('/api/v1/hr/attendance/today')
            ->assertForbidden()
            ->assertJsonPath('code', 'hr.attendance.no_employee');
    }

    public function test_today_requires_the_read_permission_once_it_is_declared(): void
    {
        $org = $this->organization();
        DB::table('base_permissions')->insertOrIgnore(['code' => 'hr.attendance.read']);
        $user = $this->memberWith($org);
        $this->fakeLookup([$user->id.'|'.$org => (string) Str::uuid()]);
        $this->actingAs($user)->withSession(['organization_id' => $org]);

        $this->getJson('/api/v1/hr/attendance/today')->assertForbidden();
    }

    public function test_today_is_refused_for_an_anonymous_visitor(): void
    {
        $this->getJson('/api/v1/hr/attendance/today')->assertUnauthorized();
    }
}
