<?php

declare(strict_types=1);

namespace Afree\Hr\Infrastructure;

use Afree\Base\Tenancy\OrganizationContext;
use Afree\Hr\Application\Leave\EmployeeScope;
use Afree\Hr\Infrastructure\Models\Employee;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

final readonly class TeamEmployeeScope implements EmployeeScope
{
    public function __construct(private OrganizationContext $context) {}

    public function manages(int $userId, string $organizationId, string $employeeId): bool
    {
        return Str::isUuid($employeeId) && $this->managedEmployeeIds($userId, $organizationId, $employeeId) !== [];
    }

    /** @return list<string> */
    public function managedEmployeeIds(int $userId, string $organizationId, ?string $employeeId = null): array
    {
        if (! Str::isUuid($organizationId) || ! $this->context->allows($userId, $organizationId)
            || ! Schema::hasTable('hr_teams') || ! Schema::hasTable('hr_team_members')) {
            return [];
        }

        return DB::table('hr_teams as team')
            ->join('hr_team_members as member', function (JoinClause $join): void {
                $join->on('member.team_id', '=', 'team.id')
                    ->on('member.organization_id', '=', 'team.organization_id');
            })
            ->join('hr_employees as employee', function (JoinClause $join): void {
                $join->on('employee.user_id', '=', 'member.user_id')
                    ->on('employee.organization_id', '=', 'member.organization_id');
            })
            ->where('team.organization_id', $organizationId)
            ->where('team.lead_user_id', $userId)
            ->where('employee.status', Employee::STATUS_ACTIVE)
            ->when($employeeId !== null, fn ($query) => $query->where('employee.id', $employeeId))
            ->distinct()
            ->get(['employee.id', 'member.user_id'])
            ->filter(fn (object $employee): bool => $this->context->allows((int) $employee->user_id, $organizationId))
            ->pluck('id')
            ->all();
    }
}
