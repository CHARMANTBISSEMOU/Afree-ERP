<?php

declare(strict_types=1);

namespace Afree\Partners\Contracts\Exceptions;

use DomainException;

final class PartnerArchived extends DomainException
{
    public const CODE = 'partners.archived';

    public function __construct(public readonly string $partnerId)
    {
        parent::__construct(self::CODE);
    }
}
