<?php

declare(strict_types=1);

namespace Afree\Crm\Application\Conversion;

use InvalidArgumentException;

/**
 * Décision de conversion saisie par le commercial.
 * kind et taxId ne servent qu'à la création : ils sont transmis à Partenaires, jamais stockés dans le CRM.
 */
final readonly class ConversionDecision
{
    public function __construct(
        public ConversionMode $mode,
        public ?string $partnerId = null,
        public string $kind = 'company',
        public ?string $taxId = null,
    ) {
        if ($mode === ConversionMode::UseExisting && ($partnerId === null || trim($partnerId) === '')) {
            throw new InvalidArgumentException('crm.conversion.partner_required');
        }
        if (! in_array($kind, ['company', 'individual'], true)) {
            throw new InvalidArgumentException('crm.conversion.invalid_kind');
        }
    }

    public static function create(string $kind = 'company', ?string $taxId = null): self
    {
        $taxId = $taxId === null ? null : trim($taxId);

        return new self(ConversionMode::Create, null, $kind, $taxId === '' ? null : $taxId);
    }

    public static function useExisting(string $partnerId): self
    {
        return new self(ConversionMode::UseExisting, $partnerId);
    }
}
