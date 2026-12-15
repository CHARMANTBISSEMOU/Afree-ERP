<?php

declare(strict_types=1);

namespace Afree\Hr\Tests\Feature;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Hr\Application\Attendance\AttendanceService;
use App\Models\User;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class AttendanceCorrectionApiTest extends TestCase
{
    use RefreshDatabase;

    private function utc(string $modifier): DateTimeImmutable
    {
        return new DateTimeImmutable($modifier, new DateTimeZone('UTC'));
    }

    private function service(): AttendanceService
    {
        return $this->app->make(AttendanceService::class);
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

    private function openRecord(string $org): string
    {
        return $this->service()->checkIn($org, (string) Str::uuid(), $this->utc('-3 hours'))->id;
    }

    public function test_an_administrator_corrects_an_open_record_and_the_trace_is_written(): void
    {
        $org = $this->organization();
        $admin = $this->memberWith($org, ['hr.attendance.correct']);
        $id = $this->openRecord($org);
        $this->actAs($admin, $org);

        $this->patchJson('/api/v1/hr/attendance/'.$id, [
            'check_out_at' => $this->utc('-1 hour')->format(DATE_ATOM),
            'reason' => 'Départ oublié',
        ])->assertOk()->assertJsonPath('data.status', 'corrected');

        $this->assertSame(1, DB::table('hr_attendance_corrections')->count());
        $this->assertSame($admin->id, (int) DB::table('hr_attendance_corrections')->value('corrected_by'));
    }

    public function test_the_module_permission_alone_is_not_enough_to_correct(): void
    {
        $org = $this->organization();
        $id = $this->openRecord($org);
        $this->actAs($this->memberWith($org), $org);

        $this->patchJson('/api/v1/hr/attendance/'.$id, [
            'check_out_at' => $this->utc('-1 hour')->format(DATE_ATOM),
            'reason' => 'Départ oublié',
        ])->assertForbidden();

        $this->assertSame(0, DB::table('hr_attendance_corrections')->count());
    }

    public function test_overlap_is_refused_without_changing_the_record_or_audit_and_adjacent_times_are_allowed(): void
    {
        $org = $this->organization();
        $employee = (string) Str::uuid();
        $first = $this->service()->checkIn($org, $employee, $this->utc('2026-01-05 08:00'));
        $this->service()->checkOut($org, $employee, $this->utc('2026-01-05 09:00'));
        $this->service()->checkIn($org, $employee, $this->utc('2026-01-05 10:00'));
        $this->service()->checkIn($org, (string) Str::uuid(), $this->utc('2026-01-05 09:30'));
        $this->actAs($this->memberWith($org, ['hr.attendance.correct']), $org);
        $url = '/api/v1/hr/attendance/'.$first->id;

        $this->patchJson($url, ['check_out_at' => '2026-01-05T10:01:00Z', 'reason' => 'Correction'])
            ->assertConflict()->assertJsonPath('code', 'hr.attendance.overlap');
        $this->assertDatabaseCount('hr_attendance_corrections', 0);
        $this->assertSame('09:00', $first->fresh()->check_out_at->format('H:i'));

        $this->patchJson($url, ['check_out_at' => '2026-01-05T11:00:00+01:00', 'reason' => 'Correction'])
            ->assertOk()->assertJsonPath('data.check_out_at', '2026-01-05T10:00:00Z');
        $this->assertDatabaseCount('hr_attendance_corrections', 1);
        $this->assertSame('10:00', $first->fresh()->check_out_at->format('H:i'));
    }


    public function test_a_reason_is_required(): void
    {
        $org = $this->organization();
        $id = $this->openRecord($org);
        $this->actAs($this->memberWith($org, ['hr.attendance.correct']), $org);

        $this->patchJson('/api/v1/hr/attendance/'.$id, ['check_out_at' => $this->utc('-1 hour')->format(DATE_ATOM)])
            ->assertUnprocessable();
    }

    public function test_at_least_one_time_is_required(): void
    {
        $org = $this->organization();
        $id = $this->openRecord($org);
        $this->actAs($this->memberWith($org, ['hr.attendance.correct']), $org);

        $this->patchJson('/api/v1/hr/attendance/'.$id, ['reason' => 'Rien à changer'])->assertUnprocessable();
    }

    public function test_a_time_in_the_future_is_refused_with_its_code(): void
    {
        $org = $this->organization();
        $id = $this->openRecord($org);
        $this->actAs($this->memberWith($org, ['hr.attendance.correct']), $org);

        $this->patchJson('/api/v1/hr/attendance/'.$id, [
            'check_out_at' => $this->utc('+1 day')->format(DATE_ATOM),
            'reason' => 'Trop tard',
        ])->assertUnprocessable()->assertJsonPath('code', 'hr.attendance.in_future');

        $this->assertSame(0, DB::table('hr_attendance_corrections')->count());
    }

    public function test_a_record_of_another_organization_is_not_found(): void
    {
        $org = $this->organization();
        $foreignRecord = $this->openRecord((string) Str::uuid());
        $this->actAs($this->memberWith($org, ['hr.attendance.correct']), $org);

        $this->patchJson('/api/v1/hr/attendance/'.$foreignRecord, [
            'check_out_at' => $this->utc('-1 hour')->format(DATE_ATOM),
            'reason' => 'Autre organisation',
        ])->assertNotFound()->assertJsonPath('code', 'hr.attendance.not_found');

        $this->assertSame(0, DB::table('hr_attendance_corrections')->count());
    }

    public function test_the_history_lists_every_correction(): void
    {
        $org = $this->organization();
        $admin = $this->memberWith($org, ['hr.attendance.correct']);
        $id = $this->openRecord($org);
        $this->service()->correct($org, $id, null, $this->utc('-1 hour'), 'Premier motif', $this->utc('now'), $admin->id);
        $this->service()->correct($org, $id, null, $this->utc('-2 hours'), 'Second motif', $this->utc('now'), $admin->id);
        $this->actAs($admin, $org);

        $data = $this->getJson('/api/v1/hr/attendance/'.$id.'/corrections')->assertOk()->json('data');

        $this->assertCount(2, $data);
        $this->assertSame(['Premier motif', 'Second motif'], collect($data)->pluck('reason')->sort()->values()->all());
    }

    public function test_the_history_requires_the_correct_permission(): void
    {
        $org = $this->organization();
        $id = $this->openRecord($org);
        $this->actAs($this->memberWith($org), $org);

        $this->getJson('/api/v1/hr/attendance/'.$id.'/corrections')->assertForbidden();
    }

    public function test_an_anonymous_visitor_is_refused(): void
    {
        $this->patchJson('/api/v1/hr/attendance/'.Str::uuid(), ['reason' => 'x'])->assertUnauthorized();
        $this->getJson('/api/v1/hr/attendance/'.Str::uuid().'/corrections')->assertUnauthorized();
    }
}
