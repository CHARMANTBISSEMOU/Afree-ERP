<?php

declare(strict_types=1);

namespace Afree\Partners\Contracts\Exceptions;

use DomainException;

/**
 * Erreur de contrat signalant qu'aucun partenaire ne correspond à l'identifiant demandé.
 *
 * Concepts POO / PHP utilisés :
 * - Héritage : spécialise `DomainException` pour distinguer une absence métier d'une erreur technique.
 * - La propriété `partnerId` conserve le contexte utile à l'appelant.
 * - `final` et `readonly` gardent cette représentation d'erreur stable.
 */
final class PartnerNotFound extends DomainException
{
    public const CODE = 'partners.not_found';

    public function __construct(public readonly string $partnerId)
    {
        parent::__construct(self::CODE);
    }
}
