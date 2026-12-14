<?php

declare(strict_types=1);

namespace Afree\Hr\Domain\Attendance;

use DateTimeImmutable;

final class AttendanceRecord
{
    private function __construct(
        public readonly string $employeeId,
        public readonly DateTimeImmutable $checkInAt,
        private ?DateTimeImmutable $checkOutAt = null,
    ) {}

    public static function checkIn(string $employeeId, DateTimeImmutable $at, ?self $open): self
    {
        if ($open !== null && $open->isOpen()) {
            throw AttendanceException::alreadyCheckedIn();
        }

        return new self($employeeId, $at);
    }

    /** Reconstruit un pointage déjà enregistré (lu en base). */
    public static function restore(string $employeeId, DateTimeImmutable $checkInAt, ?DateTimeImmutable $checkOutAt): self
    {
        return new self($employeeId, $checkInAt, $checkOutAt);
    }

    public function checkOut(DateTimeImmutable $at): void
    {
        if (! $this->isOpen()) {
            throw AttendanceException::notCheckedIn();
        }
        if ($at < $this->checkInAt) {
            throw AttendanceException::checkOutBeforeCheckIn();
        }
        $this->checkOutAt = $at;
    }

    public function isOpen(): bool
    {
        return $this->checkOutAt === null;
    }

    public function checkOutAt(): ?DateTimeImmutable
    {
        return $this->checkOutAt;
    }
}
