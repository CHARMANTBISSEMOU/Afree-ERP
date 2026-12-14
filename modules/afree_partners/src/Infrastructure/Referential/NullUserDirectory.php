<?php

declare(strict_types=1);

namespace Afree\Partners\Infrastructure\Referential;

use Afree\Partners\Application\Referential\SalesRepOption;
use Afree\Partners\Application\Referential\UserDirectoryGateway;

/**
 * Implémentation de repli lorsque l'annuaire utilisateurs est désactivé ou indisponible (tâche B5).
 *
 * Concepts POO / PHP utilisés :
 * - Patron Null Object : masque le champ « Responsable commercial » dans l'interface sans lever d'erreur.
 */
final class NullUserDirectory implements UserDirectoryGateway
{
    public function isAvailable(string $organizationId = ''): bool
    {
        return false;
    }

    public function listActiveUsers(string $organizationId): array
    {
        return [];
    }

    public function findActiveUser(string $organizationId, int $userId): ?SalesRepOption
    {
        return null;
    }

    public function existsInOrganization(string $organizationId, int $userId): bool
    {
        return false;
    }
}
