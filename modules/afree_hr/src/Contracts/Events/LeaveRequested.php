<?php
declare(strict_types=1);

namespace Afree\Hr\Contracts\Events;

use DateTimeImmutable;

final readonly class LeaveRequested
{
    public const VERSION = 1;

    public function __construct(
        public string $eventId,
        public DateTimeImmutable $occurredAt,
        public string $organizationId,
        public string $leaveRequestId,
        public string $employeeId,
        public int $version = self::VERSION,
    ) {}
}
