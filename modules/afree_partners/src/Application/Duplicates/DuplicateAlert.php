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
 * - array_values(array_filter(...)) : garde les éléments autorisés et renumérote la liste.
 */
final class DuplicateAlert
{
    /** On cherche plus large que l'affichage, car certains résultats seront masqués par les droits. */
    private const SEARCH_LIMIT = 50;

    public function __construct(
        private readonly DuplicateDetector $detector,
        private readonly PartnersGate $gate,
    ) {}

    /** @return list<DuplicateMatch> */
    public function forPartner(Partner $partner, int $userId, int $limit = 5): array
    {
        $readable = array_values(array_filter(
            $this->detector->findForPartner($partner, self::SEARCH_LIMIT),
            fn (DuplicateMatch $match): bool => $this->gate->allowsAny($userId, $partner->organization_id, 'read', $match->entry->roles),
        ));

        return array_slice($readable, 0, $limit);
    }
}
