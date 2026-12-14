<?php

declare(strict_types=1);

namespace Afree\Partners\Infrastructure\Referential;

use Afree\Partners\Application\Referential\UserDirectoryGateway;

/**
 * Implémentation de repli lorsque le contrat UserDirectory d'Organisation est absent ou inactif (tâche B5).
 *
 * Concepts POO / PHP utilisés :
 * - Patron Null Object : remplace les vérifications conditionnelles partout par un objet inoffensif qui masque le champ.
 */
final class NullUserDirectory implements UserDirectoryGateway
{
    public function isAvailable(): bool
    {
        return false;
    }

    public function listActiveUsers(string $organizationId): array
    {
        return [];
    }

    public function existsInOrganization(string $organizationId, int $userId): bool
    {
        return false;
    }
}
