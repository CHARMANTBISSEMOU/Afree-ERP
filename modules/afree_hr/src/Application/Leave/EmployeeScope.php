<?php

declare(strict_types=1);

namespace Afree\Hr\Application\Leave;

/**
 * Dit si un responsable gère l'équipe d'un employé.
 * L'implémentation réelle viendra du bloc « Équipes et départements ».
 */
interface EmployeeScope
{
    public function manages(int $userId, string $organizationId, string $employeeId): bool;
}