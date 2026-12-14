<?php

declare(strict_types=1);

namespace Afree\Purchase\Domain;

use DomainException;

/**
 * Exception métier du module Achats portant un code stable et un statut HTTP.
 */
final class PurchaseDomainException extends DomainException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $httpStatus = 422,
    ) {
        parent::__construct($message);
    }
}
