<?php

declare(strict_types=1);

namespace Afree\Partners\Infrastructure\Referential;

use Afree\Base\Contracts\Dto\OrganizationUser;
use Afree\Base\Contracts\Services\UserDirectory;
use Afree\Partners\Application\Referential\SalesRepOption;
use Afree\Partners\Application\Referential\UserDirectoryGateway;

final readonly class BaseUserDirectory implements UserDirectoryGateway
{
    public function __construct(private UserDirectory $directory) {}

    public function isAvailable(string $organizationId = ''): bool
    {
        return $this->directory->isAvailable($organizationId);
    }

    public function listActiveUsers(string $organizationId): array
    {
        return array_map(self::option(...), $this->directory->listActiveUsers($organizationId));
    }

    public function findActiveUser(string $organizationId, int $userId): ?SalesRepOption
    {
        $user = $this->directory->findActiveUser($organizationId, $userId);

        return $user === null ? null : self::option($user);
    }

    public function existsInOrganization(string $organizationId, int $userId): bool
    {
        return $this->directory->existsInOrganization($organizationId, $userId);
    }

    private static function option(OrganizationUser $user): SalesRepOption
    {
        return new SalesRepOption($user->id, $user->name, $user->contact);
    }
}
