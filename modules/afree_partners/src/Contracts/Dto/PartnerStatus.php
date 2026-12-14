<?php

declare(strict_types=1);

namespace Afree\Partners\Contracts\Dto;

/**
 * Valeurs de statut que le contrat public peut transmettre aux autres modules.
 *
 * Concepts POO / PHP utilisés :
 * - Enum adossé à une chaîne (`string`) : chaque cas a une valeur stable sérialisable en JSON.
 * - Type fermé : le code appelant ne peut choisir que `Active` ou `Archived`, sans chaîne inventée.
 */
enum PartnerStatus: string
{
    case Active = 'active';
    case Archived = 'archived';
}
