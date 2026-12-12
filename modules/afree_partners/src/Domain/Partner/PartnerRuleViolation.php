<?php

declare(strict_types=1);

namespace Afree\Partners\Domain\Partner;

use DomainException;

/** Règle métier non respectée (réponse 422 ou 409 selon errorCode).
 *
 * Concepts POO / PHP utilisés :
 * - Héritage d'exception : étend DomainException (exception « métier » de la bibliothèque standard PHP).
 * - Constructeur privé + méthodes de fabrique statiques (noRole(), archived()) : patron « named constructor », chaque cas d'erreur a un nom clair.
 * - Propriétés publiques readonly : lisibles par tous, non modifiables après création ; l'exception est un objet immuable.
 */
final class PartnerRuleViolation extends DomainException
{
    private function __construct(public readonly string $errorCode, public readonly string $field, public readonly int $status)
    {
        parent::__construct($errorCode);
    }

    public static function noRole(): self
    {
        return new self('partners.role_required', 'roles', 422);
    }

    public static function archived(): self
    {
        return new self('partners.archived', 'status', 409);
    }
}
