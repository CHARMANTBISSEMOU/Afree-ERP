<?php

declare(strict_types=1);

namespace Afree\Hr\Contracts\Exceptions;

use DomainException;

/**
 * Concepts POO / PHP utilisés :
 * - Héritage : DomainException est l'exception prévue par PHP pour une règle métier violée.
 * - Constante de classe CODE : le code d'erreur de la forme hr.motif, lisible par les autres modules.
 * - Propriété readonly promue : l'identifiant du département reste accessible à qui attrape l'erreur.
 *
 * Levée quand un département demandé n'existe pas dans l'organisation.
 */
final class DepartmentNotFound extends DomainException
{
    public const CODE = 'hr.department_not_found';

    public function __construct(public readonly string $departmentId)
    {
        parent::__construct(self::CODE);
    }
}