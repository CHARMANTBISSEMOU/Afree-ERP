<?php
declare(strict_types=1);

namespace Afree\Hr\Domain\Leave;

final class LeaveBalance
{
    public function __construct(
        public readonly string $employeeId,
        private int $available,
        private int $pending = 0,
    ) {}

    public function available(): int
    {
        return $this->available;
    }

    public function pending(): int
    {
        return $this->pending;
    }

    public function remaining(): int
    {
        return $this->available - $this->pending;
    }

    public function requireEmployee(string $employeeId): void
    {
        if ($this->employeeId !== $employeeId) {
            throw LeaveException::wrongEmployeeBalance();
        }
    }

    public function reserve(int $days): void
    {
        if ($days > $this->remaining()) {
            throw LeaveException::insufficientBalance($this->remaining(), $days);
        }
        $this->pending += $days;
    }

    public function commit(int $days): void
    {
        $this->pending -= $days;
        $this->available -= $days;
    }

    public function refund(int $days): void
    {
        $this->available += $days;
    }

    public function release(int $days): void
    {
        $this->pending -= $days;
    }
}
