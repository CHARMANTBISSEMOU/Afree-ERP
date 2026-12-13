<?php

declare(strict_types=1);

namespace Afree\Crm\Application\Conversion;

/** Réponse de ConvertLead : ce qui s'est passé et, si connu, la fiche client concernée. */
final readonly class ConversionResult
{
    private function __construct(
        public ConversionOutcome $outcome,
        public ?string $customerId = null,
        public ?string $customerReference = null,
        public ?string $customerName = null,
        public bool $reused = false,
    ) {}

    public static function converted(string $id, string $reference, string $name, bool $reused): self
    {
        return new self(ConversionOutcome::Converted, $id, $reference, $name, $reused);
    }

    public static function alreadyConverted(string $customerId): self
    {
        return new self(ConversionOutcome::AlreadyConverted, $customerId, reused: true);
    }

    public static function archived(string $partnerId): self
    {
        return new self(ConversionOutcome::Archived, $partnerId);
    }

    public static function duplicateTaxId(string $existingId): self
    {
        return new self(ConversionOutcome::DuplicateTaxId, $existingId);
    }

    public static function failed(ConversionOutcome $outcome): self
    {
        return new self($outcome);
    }

    public function isLinked(): bool
    {
        return in_array($this->outcome, [ConversionOutcome::Converted, ConversionOutcome::AlreadyConverted], true);
    }
}
