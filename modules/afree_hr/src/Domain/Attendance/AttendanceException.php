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

    public static function reasonRequired(): self
    {
        return new self('Un motif est obligatoire pour corriger un pointage.', 'hr.attendance.reason_required');
    }

    public static function inFuture(): self
    {
        return new self('Un pointage ne peut pas être situé dans le futur.', 'hr.attendance.in_future');
    }

    public static function nothingToCorrect(): self
    {
        return new self('La correction ne change rien.', 'hr.attendance.no_change');
    }

    public static function overlap(): self
    {
        return new self('La période chevauche un autre pointage de ce salarié.', 'hr.attendance.overlap');
    }

    public static function notFound(): self
    {
        return new self('Pointage introuvable.', 'hr.attendance.not_found');
    }
}
