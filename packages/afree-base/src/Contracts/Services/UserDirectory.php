<?php

declare(strict_types=1);

namespace Afree\Base\Contracts\Services;

use Afree\Base\Contracts\Dto\OrganizationUser;

/** Annuaire en lecture seule pour les modules qui gèrent les utilisateurs d'une organisation. */
interface UserDirectory
{
    public function isAvailable(string $organizationId = ''): bool;

    /** @return list<OrganizationUser> */
    public function listActiveUsers(string $organizationId): array;

    public function findActiveUser(string $organizationId, int $userId): ?OrganizationUser;

    public function existsInOrganization(string $organizationId, int $userId): bool;
}
