<?php

declare(strict_types=1);

namespace Afree\Hr\Infrastructure;

use Afree\Hr\Contracts\Services\LeaveScope;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class DatabaseLeaveScope implements LeaveScope
{
    public function managesEmployee(int $managerUserId, string $organizationId, string $employeeId): bool
    {
        return $this->managedEmployeesQuery($managerUserId, $organizationId)
            ?->where('hr_employees.id', $employeeId)
            ->exists() ?? false;
    }

    public function managedEmployeeIds(int $managerUserId, string $organizationId): array
    {
        return $this->managedEmployeesQuery($managerUserId, $organizationId)
            ?->pluck('hr_employees.id')
            ->map(static fn ($id): string => (string) $id)
            ->all() ?? [];
    }

    private function managedEmployeesQuery(int $managerUserId, string $organizationId): ?Builder
    {
        if (! Schema::hasTable('hr_team_members')
            || ! Schema::hasTable('hr_teams')
            || ! Schema::hasTable('hr_employees')
            || ! Schema::hasColumns('hr_team_members', ['organization_id', 'team_id', 'user_id'])
            || ! Schema::hasColumns('hr_teams', ['organization_id', 'lead_user_id'])
            || ! Schema::hasColumns('hr_employees', ['organization_id', 'user_id'])) {
            return null;
        }

        return DB::table('hr_team_members')
            ->join('hr_teams', function ($join): void {
                $join->on('hr_teams.id', '=', 'hr_team_members.team_id')
                    ->on('hr_teams.organization_id', '=', 'hr_team_members.organization_id');
            })
            ->join('hr_employees', function ($join): void {
                $join->on('hr_employees.user_id', '=', 'hr_team_members.user_id')
                    ->on('hr_employees.organization_id', '=', 'hr_team_members.organization_id');
            })
            ->where('hr_team_members.organization_id', $organizationId)
            ->where('hr_teams.lead_user_id', $managerUserId)
            ->select('hr_employees.id')
            ->distinct();
    }
}
