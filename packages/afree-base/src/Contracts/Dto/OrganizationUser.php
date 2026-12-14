<?php

declare(strict_types=1);

namespace Afree\Base\Contracts\Dto;

final readonly class OrganizationUser
{
    public function __construct(
        public int $id,
        public string $name,
        public ?string $contact,
    ) {}
}
