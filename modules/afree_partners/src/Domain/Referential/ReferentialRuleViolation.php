<?php

declare(strict_types=1);

namespace Afree\Partners\Domain\Referential;

use DomainException;

/**
 * Exception métier pour les référentiels partenaires (catégories et conditions de paiement).
 */
final class ReferentialRuleViolation extends DomainException
{
    private function __construct(
        public readonly string $errorCode,
        public readonly string $field,
        public readonly int $status,
    ) {
        parent::__construct($errorCode);
    }

    public static function duplicateCategory(): self
    {
        return new self('partners.duplicate_category', 'name', 409);
    }

    public static function duplicatePaymentTerm(): self
    {
        return new self('partners.duplicate_payment_term', 'code', 409);
    }

    public static function negativeDays(): self
    {
        return new self('partners.invalid_payment_days', 'days', 422);
    }
}
