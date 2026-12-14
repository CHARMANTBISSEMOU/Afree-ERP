<?php

declare(strict_types=1);

namespace Afree\Organisation\Contracts\Dto;

/**
 * Représentation publique et immuable du profil officiel d'une organisation.
 *
 * Destinée aux autres modules métier (Ventes, Facturation, Pilotage…) :
 * n'expose ni modèle Eloquent ni contenu binaire du logo.
 */
final readonly class OrganizationProfile
{
    public function __construct(
        public string $id,
        public string $organizationId,
        public string $legalName,
        public ?string $taxId,
        public ?string $address,
        public ?string $country,
        public ?string $city,
        public ?string $email,
        public ?string $phone,
        public string $currency,
        public ?float $latitude,
        public ?float $longitude,
        public ?string $logoFileId,
        public bool $hasLogo,
        public ?string $updatedAt,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'organization_id' => $this->organizationId,
            'legal_name' => $this->legalName,
            'tax_id' => $this->taxId,
            'address' => $this->address,
            'country' => $this->country,
            'city' => $this->city,
            'email' => $this->email,
            'phone' => $this->phone,
            'currency' => $this->currency,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'logo_file_id' => $this->logoFileId,
            'has_logo' => $this->hasLogo,
            'updated_at' => $this->updatedAt,
        ];
    }
}
