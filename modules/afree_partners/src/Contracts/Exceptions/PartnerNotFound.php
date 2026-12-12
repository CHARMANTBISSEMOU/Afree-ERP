<?php

declare(strict_types=1);

namespace Afree\Partners\Contracts\Exceptions;

use DomainException;

final class PartnerNotFound extends DomainException
{
    public const CODE = 'partners.not_found';

    public function __construct(public readonly string $partnerId)
    {
        parent::__construct(self::CODE);
    }
}
