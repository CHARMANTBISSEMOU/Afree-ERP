<?php

declare(strict_types=1);

namespace Afree\Sales\Domain\Quote;

/**
 * Copie des données du client prise à la création du devis.
 * Modifier ou archiver la fiche client ne change pas le devis (contrat Partenaires, règle 3).
 */
final readonly class CustomerSnapshot
{
    /** @param array<string, string|null>|null $billingAddress */
    public function __construct(
        public string $customerId,
        public string $reference,
        public string $name,
        public ?string $taxId,
        public ?array $billingAddress,
        public ?int $paymentTermDays,
    ) {}
}
