<?php

declare(strict_types=1);

namespace Afree\Hr\Application\Leave;

/** Qui agit, et pour quelle organisation. */
final readonly class LeaveActor
{
    public function __construct(
        public int $userId,
        public string $organizationId,
    ) {}
}