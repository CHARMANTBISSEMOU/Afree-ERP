<?php

declare(strict_types=1);

namespace Afree\Partners\Contracts\Services;

use Afree\Partners\Contracts\Dto\PartnerOption;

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
