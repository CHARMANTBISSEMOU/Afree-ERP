<?php
declare(strict_types=1);

namespace Afree\Organisation;

final readonly class OrganizationProfileUpdated
{
    public function __construct(public string $organizationId, public string $profileId) {}
}
