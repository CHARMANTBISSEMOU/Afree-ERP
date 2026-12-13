<?php

declare(strict_types=1);

namespace Afree\Partners\Contracts\Dto;

/**
 * Adresse telle que les autres modules la recopient sur leurs documents. country : code ISO à 2 lettres.
 *
 * Concepts POO / PHP utilisés :
 * - DTO (`Data Transfer Object`) : transporte une adresse sans exposer le modèle Eloquent du module.
 * - `final readonly class` : l'objet ne peut pas être étendu et ses propriétés ne changent plus après sa construction.
 * - Type nullable (`?string`) : les lignes secondaires, région et code postal peuvent ne pas être renseignés.
 */
final readonly class AddressSummary
{
    public function __construct(
        public string $line1,
        public ?string $line2,
        public string $city,
        public ?string $region,
        public ?string $postalCode,
        public string $country,
    ) {}
}
