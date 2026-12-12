<?php

declare(strict_types=1);

namespace Afree\Partners\Contracts\Services;

use Afree\Partners\Contracts\Dto\SupplierSummary;
use Afree\Partners\Contracts\Exceptions\PartnerArchived;
use Afree\Partners\Contracts\Exceptions\PartnerNotFound;

/** Lecture des fournisseurs. Chaque appel est limité à une organisation. */
interface SupplierQuery
{
    /** Renvoie aussi un partenaire archivé, pour afficher les anciens documents. */
    public function findById(string $organizationId, string $id): ?SupplierSummary;

    public function exists(string $organizationId, string $id): bool;

    /**
     * À utiliser avant de créer un nouveau document.
     *
     * @throws PartnerNotFound
     * @throws PartnerArchived
     */
    public function requireActive(string $organizationId, string $id): SupplierSummary;
}
