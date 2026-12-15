<?php

declare(strict_types=1);

namespace Afree\Partners\Application\Duplicates;

use Afree\Partners\Domain\Partner\Partner;
use Afree\Partners\Security\PartnersGate;

/**
 * Prépare l'alerte affichée sur la fiche : les doublons possibles que CET utilisateur a le droit de lire.
 * Un utilisateur qui ne lit que les fournisseurs ne voit pas qu'un client existe sous le même e-mail.
 *
 * Concepts POO / PHP utilisés :
 * - Injection de dépendances : DuplicateDetector et PartnersGate arrivent par le constructeur, fournis par le conteneur.
 * - Propriétés promues private readonly : déclarées et affectées en une seule ligne du constructeur.
 * - Les rôles lisibles sont résolus une fois et les résultats sont filtrés avant le classement et la limite.
 */
final class DuplicateAlert
{
    public function __construct(
        private readonly DuplicateDetector $detector,
        private readonly PartnersGate $gate,
    ) {}

    /** @return list<DuplicateMatch> */
    public function forPartner(Partner $partner, int $userId, int $limit = 5): array
    {
        $roles = array_filter(
            PartnersGate::ROLES,
            fn (string $role): bool => $this->gate->allows(
                $userId, $partner->organization_id, PartnersGate::code($role, 'read'),
            ),
        );

        return $this->detector->findForPartner(
            $partner,
            $limit,
            static fn (DuplicateEntry $entry): bool => array_intersect($roles, $entry->roles) !== [],
        );
    }
}
