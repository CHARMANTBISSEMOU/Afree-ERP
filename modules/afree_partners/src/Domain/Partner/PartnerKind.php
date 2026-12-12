<?php

declare(strict_types=1);

namespace Afree\Partners\Domain\Partner;

/**
 * Concepts POO / PHP utilisés :
 * - Enum « backed » (PHP 8.1) : liste fermée de valeurs, chacune liée à une chaîne stockée en base.
 * - PartnerKind::from('company') convertit la chaîne en cas d'enum et lève une erreur si la valeur est inconnue.
 */
enum PartnerKind: string
{
    case Company = 'company';
    case Individual = 'individual';
}
