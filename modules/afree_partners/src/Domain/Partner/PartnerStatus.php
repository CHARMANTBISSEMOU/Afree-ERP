<?php

declare(strict_types=1);

namespace Afree\Partners\Domain\Partner;

/**
 * Concepts POO / PHP utilisés :
 * - Enum « backed » (PHP 8.1) : remplace les chaînes magiques 'active'/'archived' ; une faute de frappe devient une erreur détectée.
 */
enum PartnerStatus: string
{
    case Active = 'active';
    case Archived = 'archived';
}
