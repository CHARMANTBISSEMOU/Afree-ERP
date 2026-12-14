<?php

declare(strict_types=1);

namespace Afree\Hr\Application\Exceptions;

use DomainException;

/**
 * Levée quand une organisation a déjà un département non supprimé portant ce nom,
 * sans tenir compte de la casse (« Ventes » et « ventes » sont le même nom).
 */
final class DepartmentNameAlreadyUsed extends DomainException
{
    public const CODE = 'hr.department_name_taken';

    public function __construct(public readonly string $name)
    {
        parent::__construct(self::CODE);
    }
}