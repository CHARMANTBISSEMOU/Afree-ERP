<?php

declare(strict_types=1);

namespace Afree\Partners\Contracts\Exceptions;

use DomainException;

/**
 * Erreur de contrat renvoyée lorsqu'un nouveau document demande un partenaire archivé.
 *
 * Concepts POO / PHP utilisés :
 * - Héritage : spécialise `DomainException` en donnant un sens métier précis à l'erreur.
 * - La propriété `partnerId` transporte l'identifiant concerné avec l'exception.
 * - `final` et `readonly` rendent le type et son contexte immuables.
 */
final class PartnerArchived extends DomainException
{
    public const CODE = 'partners.archived';

    public function __construct(public readonly string $partnerId)
    {
        parent::__construct(self::CODE);
    }
}
