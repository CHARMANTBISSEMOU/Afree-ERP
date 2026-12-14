<?php

declare(strict_types=1);

namespace Afree\Partners\Domain\Address;

/**
 * Type d'adresse d'un partenaire : facturation ou livraison (tâche B3).
 *
 * Concepts POO / PHP utilisés :
 * - Enum adossée à une chaîne (backed enum PHP 8.1) : empêche toute valeur libre invalide.
 */
enum AddressType: string
{
    case Billing = 'billing';
    case Shipping = 'shipping';
}
