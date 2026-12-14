<?php

declare(strict_types=1);

namespace Afree\Hr\Contracts\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

final class LeaveApproved implements ShouldDispatchAfterCommit
{
    public const NAME = 'hr.leave.approved';
    public function __construct(
        public readonly string $organizationId,
        public readonly string $leaveRequestId,
        public readonly string $employeeId,
        public readonly int $actorUserId,
    ) {}
}
