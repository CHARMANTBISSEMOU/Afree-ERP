<?php

declare(strict_types=1);

namespace Afree\Hr\Application\Exceptions;

use DomainException;

/**
 * Levée quand un utilisateur est déjà membre de l'équipe : il n'apparaît qu'une fois dans une même équipe.
 */
final class TeamMemberAlreadyExists extends DomainException
{
    public const CODE = 'hr.team_member_exists';

    public function __construct(public readonly string $teamId, public readonly int $userId)
    {
        parent::__construct(self::CODE);
    }
}