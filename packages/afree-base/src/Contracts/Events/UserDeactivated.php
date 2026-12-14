<?php

declare(strict_types=1);

namespace Afree\Base\Contracts\Events;

final readonly class UserDeactivated
{
    public function __construct(public string $organizationId, public int $userId) {}
}
