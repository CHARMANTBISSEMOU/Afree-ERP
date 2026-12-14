<?php

declare(strict_types=1);

namespace Afree\Crm\Application\Opportunities;

use Afree\Crm\Contracts\Dto\OpportunityResult;
use Afree\Crm\Contracts\Events\OpportunityLost;
use Afree\Crm\Contracts\Events\OpportunityWon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Émet crm.opportunity.won / crm.opportunity.lost quand le résultat CHANGE vers gagné ou perdu.
 * Utilisé par l'écran (OpportunityController) et par le contrat OpportunityOutcomeRecorder,
 * pour qu'il n'y ait qu'une seule règle d'émission.
 */
final class OpportunityOutcomeEvents
{
    public static function afterChange(
        string $organizationId,
        string $opportunityId,
        ?string $previous,
        ?string $current,
        int $actorUserId,
        ?string $correlationId = null,
    ): void {
        if ($current === null || $current === $previous) {
            return;
        }
        $lead = DB::table('crm_opportunities as o')
            ->join('crm_leads as l', function ($join): void {
                $join->on('l.id', '=', 'o.lead_id')->on('l.organization_id', '=', 'o.organization_id');
            })
            ->where('o.organization_id', $organizationId)
            ->where('o.id', $opportunityId)
            ->first(['o.lead_id', 'l.converted_partner_id']);
        if ($lead === null) {
            return;
        }

        $correlationId ??= (string) Str::uuid7();
        $customerId = $lead->converted_partner_id === null ? null : (string) $lead->converted_partner_id;
        event(OpportunityResult::from($current) === OpportunityResult::Won
            ? new OpportunityWon($organizationId, $opportunityId, (string) $lead->lead_id, $customerId, $actorUserId, $correlationId)
            : new OpportunityLost($organizationId, $opportunityId, (string) $lead->lead_id, $customerId, $actorUserId, $correlationId));
    }
}
