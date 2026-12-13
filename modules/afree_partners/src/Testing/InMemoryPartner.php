<?php

declare(strict_types=1);

namespace Afree\Partners\Testing;

use Afree\Partners\Contracts\Dto\AddressSummary;
use Afree\Partners\Contracts\Dto\PartnerStatus;

/**
 * Une fiche gardée en mémoire par InMemoryPartnerStore.
 *
 * Concepts POO / PHP utilisés :
 * - Promotion de propriétés dans le constructeur : déclare et remplit les propriétés en une fois.
 * - readonly propriété par propriété : l'identité ne change pas, mais le rôle client et l'état peuvent changer.
 */
final class InMemoryPartner
{
    public PartnerStatus $status = PartnerStatus::Active;

    public function __construct(
        public readonly string $id,
        public readonly string $organizationId,
        public readonly string $reference,
        public readonly string $name,
        public bool $isCustomer,
        public readonly bool $isSupplier,
        public readonly ?string $taxId = null,
        public readonly ?string $email = null,
        public readonly ?string $phone = null,
        public readonly ?string $paymentTermId = null,
        public readonly ?AddressSummary $billingAddress = null,
        public readonly ?AddressSummary $shippingAddress = null,
        public readonly ?string $tradeName = null,
    ) {}
}
