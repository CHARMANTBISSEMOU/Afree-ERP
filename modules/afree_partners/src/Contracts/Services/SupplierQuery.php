<?php

declare(strict_types=1);

namespace Afree\Partners\Contracts\Services;

use Afree\Partners\Contracts\Dto\SupplierSummary;
use Afree\Partners\Contracts\Exceptions\PartnerArchived;
use Afree\Partners\Contracts\Exceptions\PartnerNotFound;

/**
 * Contrat de lecture des fournisseurs. Chaque appel est limité à une organisation.
 *
 * Concepts POO / PHP utilisés :
 * - Interface : fixe les méthodes des implémentations réelles et des faux utilisés en test.
 * - Abstraction : les consommateurs manipulent des DTO, pas les modèles ou tables de M02.
 * - Les exceptions typées distinguent une fiche absente d'une fiche archivée.
 */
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
