<?php

declare(strict_types=1);

namespace Afree\Hr\Domain\Attendance;

final class AttendanceException extends \DomainException
{
    private function __construct(string $message, public readonly string $errorCode)
    {
        parent::__construct($message);
    }

    public static function alreadyCheckedIn(): self
    {
        return new self('Une arrivée est déjà ouverte.', 'hr.attendance.already_checked_in');
    }

    public static function notCheckedIn(): self
    {
        return new self('Aucune arrivée ouverte.', 'hr.attendance.not_checked_in');
    }

    public static function checkOutBeforeCheckIn(): self
    {
        return new self('Le départ précède l\'arrivée.', 'hr.attendance.invalid_order');
    }
}
