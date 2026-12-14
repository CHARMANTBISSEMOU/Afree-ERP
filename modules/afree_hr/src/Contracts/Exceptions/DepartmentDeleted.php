<?php

declare(strict_types=1);

namespace Afree\Hr\Contracts\Exceptions;

use DomainException;

/**
 * Levée quand un département existe mais a été supprimé : on peut encore le lire,
 * mais on ne peut plus y rattacher personne.
 */
final class DepartmentDeleted extends DomainException
{
    public const CODE = 'hr.department_deleted';

    public function __construct(public readonly string $departmentId)
    {
        parent::__construct(self::CODE);
    }
}