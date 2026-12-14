<?php
declare(strict_types=1);

namespace Afree\Hr\Contracts\Dto;

final readonly class LeaveCalendarEntry
{
    public function __construct(
        public string $id,
        public string $organizationId,
        public string $employeeId,
        public string $startsOn,
        public string $endsOn,
        public string $status,
        public ?string $leaveTypeCode = null,
        public ?string $teamId = null,
    ) {}
}
