<?php

declare(strict_types=1);

namespace Afree\Partners\Application\Referential;

/**
 * Port interne vers l'annuaire d'utilisateurs actifs de l'entreprise (tâche B5, issue #91).
 *
 * Concepts POO / PHP utilisés :
 * - Inversion de dépendance (DIP) : la fiche Partenaires dépend de cette interface, pas de la source des comptes.
 * - Patron Null Object : NullUserDirectory masque le champ sans erreur quand l'annuaire est indisponible.
 */
interface UserDirectoryGateway
{
    public function isAvailable(string $organizationId = ''): bool;

    /** @return list<SalesRepOption> */
    public function listActiveUsers(string $organizationId): array;

    public function findActiveUser(string $organizationId, int $userId): ?SalesRepOption;

    public function existsInOrganization(string $organizationId, int $userId): bool;
}
