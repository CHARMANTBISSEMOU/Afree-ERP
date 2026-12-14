<?php

declare(strict_types=1);

namespace Afree\Hr\Infrastructure;

use Afree\Hr\Contracts\Services\LeaveScope;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class DatabaseLeaveScope implements LeaveScope
{
    public function managesEmployee(int $managerUserId, string $organizationId, string $employeeId): bool
    {
        if (! Schema::hasTable('hr_team_members')
            || ! Schema::hasTable('hr_teams')
            || ! Schema::hasColumns('hr_team_members', ['organization_id', 'team_id', 'employee_id'])
            || ! Schema::hasColumn('hr_teams', 'organization_id')) {
            return false;
        }

        $managerColumns = collect(Schema::getColumnListing('hr_teams'))
            ->intersect(['manager_user_id', 'responsible_user_id'])
            ->values();
        if ($managerColumns->isEmpty()) {
            return false;
        }

        $columns = Schema::getColumnListing('hr_team_members');
        $startColumn = in_array('effective_from', $columns, true)
            ? 'effective_from'
            : (in_array('starts_on', $columns, true) ? 'starts_on' : null);
        $endColumn = in_array('effective_to', $columns, true)
            ? 'effective_to'
            : (in_array('ends_on', $columns, true) ? 'ends_on' : null);
        if ($startColumn === null || $endColumn === null) {
            return false;
        }

        $query = DB::table('hr_team_members')
            ->join('hr_teams', 'hr_teams.id', '=', 'hr_team_members.team_id')
            ->where('hr_team_members.organization_id', $organizationId)
            ->where('hr_teams.organization_id', $organizationId)
            ->where('hr_team_members.employee_id', $employeeId)
            ->where(function ($q) use ($managerColumns, $managerUserId): void {
                foreach ($managerColumns as $column) {
                    $q->orWhere('hr_teams.'.$column, $managerUserId);
                }
            });

        $query->whereDate('hr_team_members.'.$startColumn, '<=', now())
            ->where(function ($q) use ($endColumn): void {
                $q->whereNull('hr_team_members.'.$endColumn)
                    ->orWhereDate('hr_team_members.'.$endColumn, '>=', now());
            });

        return $query->exists();
    }
}
