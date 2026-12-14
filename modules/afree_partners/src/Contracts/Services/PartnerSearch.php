<?php

declare(strict_types=1);

namespace Afree\Partners\Contracts\Services;

use Afree\Partners\Contracts\Dto\PartnerOption;

/**
 * Contrat de recherche des partenaires actifs pour les listes de sélection.
 *
 * Concepts POO / PHP utilisés :
 * - Interface : définit la signature commune des versions Eloquent et en mémoire.
 * - Abstraction : l'appelant reçoit des `PartnerOption`, sans dépendre du modèle de persistance.
 * - PHPDoc affine les types (rôle fermé et tableau de résultats) au-delà des types natifs.
 */
interface PartnerSearch
{
    /**
     * Partenaires actifs seulement, pour les listes de choix.
     *
     * @param  'customer'|'supplier'  $role
     * @return list<PartnerOption>
     */
    public function search(string $organizationId, string $term, string $role, int $limit = 20): array;
}
