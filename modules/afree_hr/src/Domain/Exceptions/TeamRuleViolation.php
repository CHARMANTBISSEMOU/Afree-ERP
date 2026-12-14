<?php

declare(strict_types=1);

namespace Afree\Hr\Domain\Exceptions;

use DomainException;

/**
 * Concepts POO / PHP utilisés :
 * - Héritage : cette exception étend DomainException, l'exception prévue par PHP pour une règle métier violée.
 * - Constructeur privé et méthodes statiques nommées : chaque règle a sa méthode (nameRequired(), nameTooLong()...),
 *   ce qui rend le code appelant lisible.
 * - final : la classe ne peut pas être étendue.
 *
 * Erreur levée quand une règle d'une équipe est violée. Le code a la forme hr.motif,
 * comme l'exige le cahier des charges.
 */
final class TeamRuleViolation extends DomainException
{
    private function __construct(private readonly string $errorCode, string $message)
    {
        parent::__construct($message);
    }

    public static function nameRequired(): self
    {
        return new self('hr.team_name_required', "Le nom de l'équipe est obligatoire.");
    }

    public static function nameTooLong(int $max): self
    {
        return new self(
            'hr.team_name_too_long',
            "Le nom de l'équipe ne doit pas dépasser {$max} caractères."
        );
    }

    public static function departmentRequired(): self
    {
        return new self('hr.team_department_required', "Une équipe doit appartenir à un département.");
    }

    public function errorCode(): string
    {
        return $this->errorCode;
    }
}