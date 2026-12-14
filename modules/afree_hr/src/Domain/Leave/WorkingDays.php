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
        $count = 0;
        for ($d = $start; $d <= $end; $d = $d->modify('+1 day')) {
            if ((int) $d->format('N') <= 5) {
                $count++;
            }
        }
        return $count;
    }
}