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
        if (! Str::isUuid($organizationId) || ! Str::isUuid($employeeId)
            || ! $this->context->allows($userId, $organizationId)
            || ! Schema::hasTable('hr_teams') || ! Schema::hasTable('hr_team_members')) {
            return false;
        }

        $employeeUserId = Employee::query()
            ->where('organization_id', $organizationId)
            ->where('status', Employee::STATUS_ACTIVE)
            ->whereKey($employeeId)
            ->value('user_id');

        if ($employeeUserId === null || ! $this->context->allows((int) $employeeUserId, $organizationId)) {
            return false;
        }

        return DB::table('hr_teams as team')
            ->join('hr_team_members as member', function (JoinClause $join): void {
                $join->on('member.team_id', '=', 'team.id')
                    ->on('member.organization_id', '=', 'team.organization_id');
            })
            ->where('team.organization_id', $organizationId)
            ->where('team.lead_user_id', $userId)
            ->where('member.user_id', $employeeUserId)
            ->exists();
    }
}
