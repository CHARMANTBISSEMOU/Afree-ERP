<?php

declare(strict_types=1);

namespace Afree\Hr\Application\Exceptions;

use DomainException;

/**
 * Levée quand une équipe demandée n'existe pas dans l'organisation.
 */
final class TeamNotFound extends DomainException
{
    public const CODE = 'hr.team_not_found';

    public function __construct(public readonly string $teamId)
    {
        parent::__construct(self::CODE);
    }
}