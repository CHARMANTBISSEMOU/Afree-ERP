<?php

declare(strict_types=1);

namespace Afree\Partners\Application\Referential;

/**
 * Port interne vers l'annuaire d'utilisateurs d'Organisation (tâche B5, issue #91).
 *
 * Concepts POO / PHP utilisés :
 * - Inversion de dépendance (DIP) : Partenaires dépend de cette interface, jamais d'une table d'Organisation.
 * - Patron Null Object : NullUserDirectory implémente cette interface quand Organisation n'expose pas UserDirectory.
 */
interface UserDirectoryGateway
{
    public function isAvailable(): bool;

    /** @return list<SalesRepOption> */
    public function listActiveUsers(string $organizationId): array;

    public function existsInOrganization(string $organizationId, int $userId): bool;
}
