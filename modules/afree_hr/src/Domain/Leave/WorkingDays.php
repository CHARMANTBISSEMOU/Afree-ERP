<?php
declare(strict_types=1);

namespace Afree\Hr\Domain\Leave;

use DateTimeImmutable;

final class WorkingDays
{
    public static function between(DateTimeImmutable $from, DateTimeImmutable $to): int
    {
        $start = $from->setTime(0, 0);
        $end = $to->setTime(0, 0);
        if ($end < $start) {
            throw LeaveException::invalidPeriod();
        }
        $totalDays = (int) $start->diff($end)->days + 1;
        $count = intdiv($totalDays, 7) * 5;
        $remainder = $totalDays % 7;
        $firstWeekday = (int) $start->format('N');
        for ($offset = 0; $offset < $remainder; $offset++) {
            if (($firstWeekday + $offset - 1) % 7 < 5) {
                $count++;
            }
        }

        return $count;
    }
}