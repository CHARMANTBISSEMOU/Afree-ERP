<?php
declare(strict_types=1);
namespace Afree\Hr\Contracts\Services;
/** Contrat public M1 : résout le dossier RH d'un compte dans une organisation donnée. */
interface EmployeeAccountResolver {
    public function findEmployeeIdByUserId(int $userId, string $organizationId): ?string;
}
