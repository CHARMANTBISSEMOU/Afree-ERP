<?php
declare(strict_types=1);

namespace Afree\Hr\Domain\Leave;

use DateTimeImmutable;

final class LeaveRequest
{
    private function __construct(
        public readonly string $employeeId,
        public readonly DateTimeImmutable $from,
        public readonly DateTimeImmutable $to,
        public readonly int $days,
        private string $status = 'pending',
    ) {}

    /** Reconstruit une demande déjà enregistrée (lecture en base). */
    public static function restore(
        string $employeeId,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        int $days,
        string $status,
    ): self {
        return new self($employeeId, $from, $to, $days, $status);
    }

    /** @param list<LeaveRequest> $existing */
    public static function submit(
        string $employeeId,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        LeaveBalance $balance,
        array $existing,
    ): self {
        $balance->requireEmployee($employeeId);
        $days = WorkingDays::between($from, $to);
        if ($days === 0) {
            throw LeaveException::noWorkingDays();
        }
        foreach ($existing as $other) {
            if ($other->employeeId === $employeeId && $other->isActive() && $other->overlaps($from, $to)) {
                throw LeaveException::overlapping();
            }
        }
        $balance->reserve($days);
        return new self($employeeId, $from, $to, $days);
    }

    public function approve(LeaveBalance $balance): void
    {
        $this->requirePending('approved');
        $balance->requireEmployee($this->employeeId);
        $balance->commit($this->days);
        $this->status = 'approved';
    }

    public function reject(LeaveBalance $balance): void
    {
        $this->requirePending('rejected');
        $balance->requireEmployee($this->employeeId);
        $balance->release($this->days);
        $this->status = 'rejected';
    }

    public function cancel(LeaveBalance $balance): void
    {
        if (! in_array($this->status, ['pending', 'approved'], true)) {
            throw LeaveException::invalidTransition($this->status, 'cancelled');
        }

        $balance->requireEmployee($this->employeeId);
        if ($this->status === 'pending') {
            $balance->release($this->days);
        } else {
            $balance->refund($this->days);
        }
        $this->status = 'cancelled';
    }

    public function status(): string
    {
        return $this->status;
    }

    public function isActive(): bool
    {
        return in_array($this->status, ['pending', 'approved'], true);
    }

    public function overlaps(DateTimeImmutable $from, DateTimeImmutable $to): bool
    {
        return $this->from <= $to && $from <= $this->to;
    }

    private function requirePending(string $target): void
    {
        if ($this->status !== 'pending') {
            throw LeaveException::invalidTransition($this->status, $target);
        }
    }
}
