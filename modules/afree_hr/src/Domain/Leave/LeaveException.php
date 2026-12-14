<?php
declare(strict_types=1);

namespace Afree\Hr\Domain\Leave;

final class LeaveException extends \DomainException
{
    private function __construct(string $message, public readonly string $errorCode)
    {
        parent::__construct($message);
    }

    public static function invalidPeriod(): self
    {
        return new self('La date de fin précède la date de début.', 'hr.leave.invalid_period');
    }

    public static function noWorkingDays(): self
    {
        return new self('La période ne contient aucun jour ouvré.', 'hr.leave.no_working_days');
    }

    public static function insufficientBalance(int $available, int $requested): self
    {
        return new self("Solde insuffisant : $available jour(s) disponible(s), $requested demandé(s).", 'hr.leave.insufficient_balance');
    }

    public static function overlapping(): self
    {
        return new self('Une demande existe déjà sur cette période.', 'hr.leave.overlapping_request');
    }

    public static function decisionNoteRequired(): self
    {
        return new self('Un motif est obligatoire pour refuser une demande.', 'hr.leave.decision_note_required');
    }

    public static function wrongEmployeeBalance(): self
    {
        return new self('Le solde de congés appartient à un autre employé.', 'hr.leave.wrong_employee_balance');
    }

    public static function invalidTransition(string $from, string $to): self
    {
        return new self("Passage impossible de $from à $to.", 'hr.leave.invalid_transition');
    }
}
