<?php

declare(strict_types=1);

namespace Afree\Partners\Contracts\Dto;

/** Instantané d'un fournisseur. */
final readonly class SupplierSummary
{
    public function __construct(
        public string $id,
        public string $reference,
        public string $name,
        public ?string $taxId,
        public ?string $email,
        public ?string $phone,
        public PartnerStatus $status,
        public ?string $paymentTermId = null,
        public ?int $paymentTermDays = null,
        public ?AddressSummary $billingAddress = null,
        public ?AddressSummary $shippingAddress = null,
    ) {}
}
