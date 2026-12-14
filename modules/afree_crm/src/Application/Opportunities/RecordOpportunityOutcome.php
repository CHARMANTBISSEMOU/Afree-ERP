<?php

declare(strict_types=1);

namespace Afree\Crm\Application\Opportunities;

use Afree\Crm\Contracts\Dto\OpportunityResult;
use Afree\Crm\Contracts\Dto\OpportunitySummary;
use Afree\Crm\Contracts\Exceptions\OpportunityAlreadyClosed;
use Afree\Crm\Contracts\Exceptions\OpportunityNotFound;
use Afree\Crm\Contracts\Services\OpportunityOutcomeRecorder;
use Afree\Crm\Contracts\Services\OpportunityQuery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/** Implémentation du contrat OpportunityOutcomeRecorder (voir docs/contracts.md). */
final class RecordOpportunityOutcome implements OpportunityOutcomeRecorder
{
    public const REASON_MAX = 190;

    public function __construct(private readonly OpportunityQuery $opportunities) {}

    public function recordWon(string $organizationId, string $opportunityId, int $actorUserId, ?string $correlationId = null): OpportunitySummary
    {
        return $this->record($organizationId, $opportunityId, OpportunityResult::Won, $actorUserId, null, $correlationId);
    }

    public function recordLost(string $organizationId, string $opportunityId, int $actorUserId, ?string $reason = null, ?string $correlationId = null): OpportunitySummary
    {
        $reason = $reason === null ? null : trim($reason);
        if ($reason !== null && mb_strlen($reason) > self::REASON_MAX) {
            throw new InvalidArgumentException('crm.opportunity.reason_too_long');
        }

        return $this->record($organizationId, $opportunityId, OpportunityResult::Lost, $actorUserId, $reason === '' ? null : $reason, $correlationId);
    }

    private function record(string $organizationId, string $opportunityId, OpportunityResult $result, int $actorUserId, ?string $reason, ?string $correlationId): OpportunitySummary
    {
        return DB::transaction(function () use ($organizationId, $opportunityId, $result, $actorUserId, $reason, $correlationId): OpportunitySummary {
            $row = DB::table('crm_opportunities')
                ->where('organization_id', $organizationId)
                ->where('id', $opportunityId)
                ->lockForUpdate()
                ->first(['id', 'result']);
            if ($row === null) {
                throw new OpportunityNotFound($opportunityId);
            }
            if ($row->result === $result->value) {
                // Rejeu : même résultat déjà enregistré, rien à écrire ni à émettre.
                return $this->opportunities->requireById($organizationId, $opportunityId);
            }
            if ($row->result !== null) {
                throw new OpportunityAlreadyClosed($opportunityId, OpportunityResult::from((string) $row->result));
            }

            $now = now();
            DB::table('crm_opportunities')->where('organization_id', $organizationId)->where('id', $opportunityId)->update([
                'result' => $result->value,
                'closed_at' => $now,
                'updated_by' => $actorUserId,
                'updated_at' => $now,
            ]);
            if ($reason !== null) {
                DB::table('crm_activities')->insert([
                    'id' => (string) Str::uuid(),
                    'organization_id' => $organizationId,
                    'opportunity_id' => $opportunityId,
                    'type' => 'note',
                    'content' => $reason,
                    'occurred_at' => $now,
                    'created_by' => $actorUserId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
            OpportunityOutcomeEvents::afterChange($organizationId, $opportunityId, null, $result->value, $actorUserId, $correlationId);

            return $this->opportunities->requireById($organizationId, $opportunityId);
        });
    }
}
