<?php

declare(strict_types=1);

namespace Afree\Hr\Tests\Support;

use Afree\Hr\Application\UserDirectory;

/**
 * Faux annuaire d'utilisateurs, réservé aux tests : on y déclare quels comptes sont membres actifs
 * de quelle organisation.
 */
final class InMemoryUserDirectory implements UserDirectory
{
    /** @var array<string, array<int, true>> */
    private array $members = [];

    public function add(string $organizationId, int $userId): void
    {
        $this->members[$organizationId][$userId] = true;
    }

    public function isActiveMember(string $organizationId, int $userId): bool
    {
        return isset($this->members[$organizationId][$userId]);
    }
}