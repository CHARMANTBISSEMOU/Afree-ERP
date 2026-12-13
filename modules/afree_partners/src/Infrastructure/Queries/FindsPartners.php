<?php

declare(strict_types=1);

namespace Afree\Partners\Infrastructure\Queries;

use Afree\Partners\Contracts\Exceptions\PartnerArchived;
use Afree\Partners\Contracts\Exceptions\PartnerNotFound;
use Afree\Partners\Domain\Partner\Partner;
use Illuminate\Support\Str;

/**
 * Lecture d'une fiche par identifiant, commune aux clients et aux fournisseurs.
 *
 * Concepts POO / PHP utilisés :
 * - Trait : code partagé par deux classes sans héritage.
 */
trait FindsPartners
{
    /** @param 'is_customer'|'is_supplier' $roleColumn */
    private function find(string $organizationId, string $id, string $roleColumn): ?Partner
    {
        // PostgreSQL refuse de comparer une colonne uuid à un texte quelconque.
        if (! Str::isUuid($id)) {
            return null;
        }

        return Partner::query()->forOrganization($organizationId)->where($roleColumn, true)->find($id);
    }

    /** @param 'is_customer'|'is_supplier' $roleColumn */
    private function findActive(string $organizationId, string $id, string $roleColumn): Partner
    {
        $partner = $this->find($organizationId, $id, $roleColumn) ?? throw new PartnerNotFound($id);
        if ($partner->isArchived()) {
            throw new PartnerArchived($id);
        }

        return $partner;
    }
}
