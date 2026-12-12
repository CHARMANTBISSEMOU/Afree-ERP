<?php

declare(strict_types=1);

namespace Afree\Partners\Contracts\Exceptions;

use DomainException;

final class DuplicatePartner extends DomainException
{
    public const CODE = 'partners.duplicate_tax_id';

    public function __construct(public readonly string $taxId, public readonly string $existingId)
    {
        parent::__construct(self::CODE);
    }
}
