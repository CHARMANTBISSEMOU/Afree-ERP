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
 * Erreur levée quand une règle d'un département est violée. Le code a la forme hr.motif,
 * comme l'exige le cahier des charges.
 */
final class DepartmentRuleViolation extends DomainException
{
    private function __construct(private readonly string $errorCode, string $message)
    {
        parent::__construct($message);
    }

    public static function nameRequired(): self
    {
        return new self('hr.department_name_required', 'Le nom du département est obligatoire.');
    }

    public static function nameTooLong(int $max): self
    {
        return new self(
            'hr.department_name_too_long',
            "Le nom du département ne doit pas dépasser {$max} caractères."
        );
    }

    public static function alreadyDeleted(): self
    {
        return new self('hr.department_already_deleted', 'Le département est déjà supprimé.');
    }

    public function errorCode(): string
    {
        return $this->errorCode;
    }
}