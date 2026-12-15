<?php

declare(strict_types=1);

namespace Afree\Hr\Contracts\Events;

/**
 * Concepts POO / PHP utilisés :
 * - Classe finale qui hérite de HrEvent et implémente name() et payload() (polymorphisme :
 *   chaque événement donne son propre nom et son propre contenu).
 * - Les concepts communs (classe abstraite, interface, méthode modèle) sont décrits dans HrEvent.
 *
 * Émis après la création d'un département. Il est consommé par d'autres modules, par exemple
 * pour rattacher des employés au nouveau département.
 */
final class DepartmentCreated extends HrEvent
{
    public function __construct(
        string $organizationId,
        string $correlationId,
        public readonly string $departmentId,
        public readonly string $departmentName,
        public readonly ?int $managerUserId = null,
    ) {
        parent::__construct($organizationId, $correlationId);
    }

    public function name(): string
    {
        return 'hr.department.created';
    }

    protected function payload(): array
    {
        return [
            'departmentId' => $this->departmentId,
            'name' => $this->departmentName,
            'managerUserId' => $this->managerUserId,
        ];
    }
}