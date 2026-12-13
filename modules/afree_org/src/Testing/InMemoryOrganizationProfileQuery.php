<?php

declare(strict_types=1);

namespace Afree\Organisation\Testing;

use Afree\Organisation\Contracts\Dto\OrganizationProfile;
use Afree\Organisation\Contracts\Services\OrganizationProfileQuery;

/**
 * Doublure en mémoire d'OrganizationProfileQuery utilisable dans les tests des autres modules.
 */
final class InMemoryOrganizationProfileQuery implements OrganizationProfileQuery
{
    /** @var array<string, OrganizationProfile> */
    private array $profiles = [];

    public function put(OrganizationProfile $profile): void
    {
        $this->profiles[$profile->organizationId] = $profile;
    }

    public function findByOrganization(string $organizationId): ?OrganizationProfile
    {
        return $this->profiles[$organizationId] ?? null;
    }

    public function currencyFor(string $organizationId, string $default = 'XAF'): string
    {
        return $this->profiles[$organizationId]?->currency ?? $default;
    }
}
