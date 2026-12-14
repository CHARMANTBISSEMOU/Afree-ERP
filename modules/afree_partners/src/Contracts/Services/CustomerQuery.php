<?php

declare(strict_types=1);

namespace Afree\Partners\Contracts\Services;

use Afree\Partners\Contracts\Dto\CustomerSummary;
use Afree\Partners\Contracts\Exceptions\PartnerArchived;
use Afree\Partners\Contracts\Exceptions\PartnerNotFound;

/**
 * Contrat de lecture des clients. Chaque appel est limité à une organisation.
 *
 * Concepts POO / PHP utilisés :
 * - Interface : fixe les méthodes que doivent fournir l'adaptateur Eloquent et le faux en mémoire.
 * - Abstraction : les modules consommateurs programment contre ce contrat, sans connaître la base.
 * - Les types de retour DTO et les exceptions rendent le résultat attendu explicite.
 */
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
