<?php

declare(strict_types=1);

namespace Afree\Crm\Contracts\Services;

use Afree\Crm\Contracts\Dto\OpportunitySummary;
use Afree\Crm\Contracts\Exceptions\OpportunityAlreadyClosed;
use Afree\Crm\Contracts\Exceptions\OpportunityNotFound;

/**
 * Enregistre l'issue d'une opportunité (par exemple quand Ventes signe ou annule un devis).
 *
 * - Idempotent : enregistrer deux fois le même résultat ne change rien et n'émet pas un second événement.
 * - Émet crm.opportunity.won ou crm.opportunity.lost après validation de la transaction.
 * - Ne crée pas de client, de devis ni de facture.
 * - Ne vérifie pas les permissions : le module appelant en est responsable.
 */
interface OpportunityOutcomeRecorder
{
    /**
     * @throws OpportunityNotFound
     * @throws OpportunityAlreadyClosed  déjà « perdue »
     */
    public function recordWon(string $organizationId, string $opportunityId, int $actorUserId, ?string $correlationId = null): OpportunitySummary;

    /**
     * @param  string|null  $reason  motif court (≤ 190 caractères), ajouté à l'historique de l'opportunité
     *
     * @throws OpportunityNotFound
     * @throws OpportunityAlreadyClosed  déjà « gagnée »
     */
    public function recordLost(string $organizationId, string $opportunityId, int $actorUserId, ?string $reason = null, ?string $correlationId = null): OpportunitySummary;
}
