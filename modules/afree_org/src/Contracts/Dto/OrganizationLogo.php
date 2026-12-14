<?php

declare(strict_types=1);

namespace Afree\Organisation\Contracts\Dto;

/**
 * Image binaire du logo officiel d'une organisation, exposée par le contrat
 * `OrganizationProfileQuery::logoFor()` pour les modules consommateurs
 * (ex. impression d'une facture ou d'un devis PDF).
 */
final readonly class OrganizationLogo
{
    public function __construct(
        public string $fileId,
        public string $mimeType,
        public string $bytes,
    ) {}

    /**
     * Retourne une URI data prête à être intégrée dans un gabarit HTML/PDF (`<img src="...">`).
     */
    public function dataUri(): string
    {
        return 'data:'.$this->mimeType.';base64,'.base64_encode($this->bytes);
    }
}
