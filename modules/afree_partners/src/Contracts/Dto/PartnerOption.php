<?php

declare(strict_types=1);

namespace Afree\Partners\Contracts\Dto;

/** Ligne d'une liste de choix. */
final readonly class PartnerOption
{
    public function __construct(
        public string $id,
        public string $reference,
        public string $name,
        public bool $isCustomer,
        public bool $isSupplier,
    ) {}
}
