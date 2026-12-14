<?php

declare(strict_types=1);

namespace Afree\Hr\Application\Exceptions;

use DomainException;

/**
 * Levée quand on veut ajouter à une équipe un utilisateur qui n'est pas un membre actif de l'organisation.
 */
final class UserNotInOrganization extends DomainException
{
    public const CODE = 'hr.user_not_in_organization';

    public function __construct(public readonly int $userId)
    {
        parent::__construct(self::CODE);
    }
}