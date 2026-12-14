<?php

declare(strict_types=1);

namespace Afree\Hr\Infrastructure\Queries;

use Afree\Hr\Contracts\Dto\LeaveCalendarEntry;
use Afree\Hr\Contracts\Services\LeaveCalendarQuery;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class EloquentLeaveCalendarQuery implements LeaveCalendarQuery
{
    public function approvedBetween(string $organizationId, string $from, string $to, ?string $teamId = null): array
    {
        if (! Str::isUuid($organizationId) || ($teamId !== null && ! Str::isUuid($teamId)) || ! $this->validDate($from) || ! $this->validDate($to) || $from > $to) {
            return [];
        }

        return DB::table('hr_leave_requests as leave')
            ->join('hr_employees as employee', static function (JoinClause $join): void {
                $join->on('employee.id', '=', 'leave.employee_id')->on('employee.organization_id', '=', 'leave.organization_id');
            })
            ->join('hr_leave_types as type', static function (JoinClause $join): void {
                $join->on('type.id', '=', 'leave.leave_type_id')->on('type.organization_id', '=', 'leave.organization_id');
            })
            ->where('leave.organization_id', $organizationId)
            ->where('leave.status', 'approved')
            ->where('leave.starts_on', '<=', $to)
            ->where('leave.ends_on', '>=', $from)
            ->when($teamId !== null, static function (Builder $query) use ($teamId): void {
                $query->whereExists(static function (Builder $members) use ($teamId): void {
                    $members->selectRaw('1')->from('hr_team_members as member')
                        ->join('hr_teams as team', static function (JoinClause $join): void {
                            $join->on('team.id', '=', 'member.team_id')->on('team.organization_id', '=', 'member.organization_id');
                        })
                        ->where('member.team_id', $teamId)
                        ->whereColumn('member.organization_id', 'leave.organization_id')
                        ->whereColumn('member.user_id', 'employee.user_id');
                });
            })
            ->orderBy('leave.starts_on')->orderBy('leave.id')
            ->get(['leave.id', 'leave.employee_id', 'leave.starts_on', 'leave.ends_on', 'leave.status', 'type.code'])
            ->map(static fn ($row): LeaveCalendarEntry => new LeaveCalendarEntry(
                $row->id, $organizationId, $row->employee_id, $row->starts_on, $row->ends_on, $row->status, $row->code, $teamId,
            ))->all();
    }

    private function validDate(string $value): bool
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $parts) === 1
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }
}
