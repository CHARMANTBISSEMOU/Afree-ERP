<?php

declare(strict_types=1);

namespace Afree\Crm\Application\Conversion;

/** Choix fait par le commercial : créer un client dans Partenaires, ou rattacher un client existant. */
enum ConversionMode: string
{
    case Create = 'create';
    case UseExisting = 'existing';
}
