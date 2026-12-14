<?php

declare(strict_types=1);

namespace Afree\Partners\Contracts\Dto;

/**
 * Ligne compacte d'une liste de choix de partenaire.
 *
 * Concepts POO / PHP utilisés :
 * - DTO immuable (`final readonly`) : seule une petite représentation publique est transmise à l'appelant.
 * - Encapsulation : les consommateurs ne reçoivent pas toutes les colonnes du modèle `Partner`.
 */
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
