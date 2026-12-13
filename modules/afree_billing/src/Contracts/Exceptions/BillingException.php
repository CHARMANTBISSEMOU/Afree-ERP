<?php

declare(strict_types=1);

namespace Afree\Billing\Contracts\Exceptions;

use DomainException;

abstract class BillingException extends DomainException
{
    abstract public function errorCode(): string;

    public function httpStatus(): int
    {
        return 409;
    }
}
