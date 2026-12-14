<?php

declare(strict_types=1);

namespace Afree\Hr\Application\Leave;

use Afree\Hr\Domain\Leave\LeaveBalance;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class LeaveHistory
{
    public static function record(
        LeaveActor $actor, string $requestId, string $employeeId, string $typeId, int $year,
        string $changeType, ?string $previousStatus, string $newStatus, LeaveBalance $balance, ?string $note,
    ): void {
        DB::table('hr_leave_request_history')->insert([
            'id' => Str::uuid7()->toString(),
            'organization_id' => $actor->organizationId,
            'leave_request_id' => $requestId,
            'employee_id' => $employeeId,
            'leave_type_id' => $typeId,
            'balance_year' => $year,
            'change_type' => $changeType,
            'previous_status' => $previousStatus,
            'new_status' => $newStatus,
            'available_days_after' => $balance->available(),
            'pending_days_after' => $balance->pending(),
            'note' => $note,
            'actor_user_id' => $actor->userId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
