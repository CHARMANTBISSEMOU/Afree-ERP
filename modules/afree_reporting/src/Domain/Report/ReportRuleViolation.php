<?php

declare(strict_types=1);

namespace Afree\Reporting\Domain\Report;

/**
 * Exception métier levée lors d'une violation de règle sur un rapport (code inconnu, période invalide, etc.).
 */
final class ReportRuleViolation extends \DomainException
{
    public function __construct(
        public readonly string $errorCode,
        public readonly string $field,
        public readonly int $status = 422,
    ) {
        parent::__construct($errorCode);
    }
}
