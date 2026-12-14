<?php

declare(strict_types=1);

namespace Afree\Hr\Application\Leave;

use DateTimeImmutable;

/** Données d'une demande de congé. */
final readonly class SubmitLeaveInput
{
    public function __construct(
        public string $employeeId,
        public string $leaveTypeId,
        public DateTimeImmutable $from,
        public DateTimeImmutable $to,
        public ?string $reason = null,
    ) {}
}