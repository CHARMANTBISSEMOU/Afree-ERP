<?php

declare(strict_types=1);

namespace Afree\Partners\Contracts\Services;

use Afree\Partners\Contracts\Dto\CustomerSummary;
use Afree\Partners\Contracts\Exceptions\PartnerArchived;
use Afree\Partners\Contracts\Exceptions\PartnerNotFound;

/** Lecture des clients. Chaque appel est limité à une organisation. */
interface CustomerQuery
{
    /** Renvoie aussi un partenaire archivé, pour afficher les anciens documents. */
    public function findById(string $organizationId, string $id): ?CustomerSummary;

    public function exists(string $organizationId, string $id): bool;

    /**
     * À utiliser avant de créer un nouveau document.
     *
     * @throws PartnerNotFound
     * @throws PartnerArchived
     */
    public function requireActive(string $organizationId, string $id): CustomerSummary;
}
