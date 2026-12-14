<?php

declare(strict_types=1);

namespace Afree\Partners\Domain\Partner;

use DomainException;

/**
 * Identifiant fiscal déjà utilisé dans l'organisation (réponse 409 partners.duplicate_tax_id).
 * Classe interne au module ; M2-E pourra la déplacer dans src/Contracts s'il la rend publique.
 *
 * Concepts POO / PHP utilisés :
 * - Exception personnalisée : un type dédié permet un catch précis (catch (DuplicatePartner $e)) sans attraper d'autres erreurs.
 * - Constante de classe CODE : le code d'erreur public est défini à un seul endroit.
 */
final class DuplicatePartner extends DomainException
{
    public const CODE = 'partners.duplicate_tax_id';

    public function __construct(public readonly string $taxId)
    {
        parent::__construct(self::CODE);
    }
}
