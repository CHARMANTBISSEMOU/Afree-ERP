<?php

declare(strict_types=1);

namespace Afree\Hr\Contracts\Dto;

final readonly class LeaveCalendarEntry
{
    public function __construct(
        public string $employeeId,
        public string $startsOn,
        public string $endsOn,
    ) {}
}
