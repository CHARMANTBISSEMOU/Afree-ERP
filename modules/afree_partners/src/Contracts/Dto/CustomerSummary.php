<?php

declare(strict_types=1);

namespace Afree\Partners\Contracts\Dto;

/**
 * Instantané d'un client remis aux modules consommateurs.
 *
 * Concepts POO / PHP utilisés :
 * - DTO immuable : cette classe expose les données utiles sans donner accès au modèle de base de données.
 * - `final readonly class` : empêche l'héritage et toute modification des propriétés après le constructeur.
 * - Composition : les adresses et le statut sont d'autres objets de contrat intégrés à cet instantané.
 */
final readonly class CustomerSummary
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
