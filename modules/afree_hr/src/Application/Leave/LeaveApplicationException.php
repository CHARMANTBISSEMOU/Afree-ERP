<?php

declare(strict_types=1);

namespace Afree\Hr\Application\Leave;

final class LeaveApplicationException extends \DomainException
{
    private function __construct(string $message, public readonly string $errorCode)
    {
        parent::__construct($message);
    }

    public static function requestNotFound(): self
    {
        return new self('Demande de congé introuvable.', 'hr.leave.request_not_found');
    }

    public static function forbiddenScope(): self
    {
        return new self("Vous ne gérez pas l'équipe de cet employé.", 'hr.leave.forbidden_scope');
    }

    public static function balanceMissing(): self
    {
        return new self('Aucun solde de congé pour cette demande.', 'hr.leave.balance_missing');
    }
}