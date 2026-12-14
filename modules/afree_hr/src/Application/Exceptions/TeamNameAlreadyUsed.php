<?php

declare(strict_types=1);

namespace Afree\Hr\Application\Exceptions;

use DomainException;

/**
 * Levée quand un département a déjà une équipe portant ce nom, sans tenir compte de la casse
 * (« Support » et « support » sont le même nom dans un département).
 */
final class TeamNameAlreadyUsed extends DomainException
{
    public const CODE = 'hr.team_name_taken';

    public function __construct(public readonly string $name)
    {
        parent::__construct(self::CODE);
    }
}