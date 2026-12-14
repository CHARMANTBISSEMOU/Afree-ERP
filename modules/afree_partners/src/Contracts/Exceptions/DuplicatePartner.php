<?php

declare(strict_types=1);

namespace Afree\Partners\Contracts\Exceptions;

use DomainException;

/**
 * Erreur de contrat signalant qu'un identifiant fiscal existe déjà dans l'organisation.
 *
 * Concepts POO / PHP utilisés :
 * - Héritage : étend `DomainException` pour rester une exception métier reconnue par PHP.
 * - Encapsulation des détails : le code d'erreur et les identifiants sont portés par l'objet exception.
 * - `final` et propriétés `readonly` : stabilisent le type et le contexte de l'erreur publique.
 */
final class DuplicatePartner extends DomainException
{
    public const CODE = 'partners.duplicate_tax_id';

    public function __construct(public readonly string $taxId, public readonly string $existingId)
    {
        parent::__construct(self::CODE);
    }
}
