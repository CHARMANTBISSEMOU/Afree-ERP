<?php

declare(strict_types=1);

namespace Afree\Partners\Contracts\Dto;

/** Adresse telle que les autres modules la recopient sur leurs documents. country : code ISO à 2 lettres. */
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
