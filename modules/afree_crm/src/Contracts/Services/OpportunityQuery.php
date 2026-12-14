<?php

declare(strict_types=1);

namespace Afree\Crm\Contracts\Services;

use Afree\Crm\Contracts\Dto\OpportunitySummary;
use Afree\Crm\Contracts\Exceptions\OpportunityNotFound;

/**
 * Lecture des opportunités par les autres modules. Toujours limitée à une organisation.
 * Ce contrat ne vérifie pas les permissions : le module appelant en est responsable.
 */
interface OpportunityQuery
{
    public function findById(string $organizationId, string $id): ?OpportunitySummary;

    /** @throws OpportunityNotFound */
    public function requireById(string $organizationId, string $id): OpportunitySummary;

    /**
     * Opportunités d'un prospect, les plus récentes d'abord.
     *
     * @return list<OpportunitySummary>
     */
    public function forLead(string $organizationId, string $leadId): array;

    /**
     * Opportunités rattachées à un client Partenaires (prospect converti), les plus récentes d'abord.
     *
     * @return list<OpportunitySummary>
     */
    public function forCustomer(string $organizationId, string $customerId): array;
}
