<?php

declare(strict_types=1);

namespace Afree\Hr\Application\Exceptions;

use DomainException;

/**
 * Levée quand on veut retirer d'une équipe un utilisateur qui n'en est pas membre.
 */
final class TeamMemberNotFound extends DomainException
{
    public const CODE = 'hr.team_member_not_found';

    public function __construct(public readonly string $teamId, public readonly int $userId)
    {
        parent::__construct(self::CODE);
    }
}