<?php

declare(strict_types=1);

namespace Afree\Crm\Infrastructure\Queries;

use Afree\Crm\Contracts\Dto\OpportunityResult;
use Afree\Crm\Contracts\Dto\OpportunitySummary;
use Afree\Crm\Contracts\Exceptions\OpportunityNotFound;
use Afree\Crm\Contracts\Services\OpportunityQuery;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Implémentation du contrat OpportunityQuery sur les tables crm_opportunities et crm_leads. */
final class DatabaseOpportunityQuery implements OpportunityQuery
{
    public function findById(string $organizationId, string $id): ?OpportunitySummary
    {
        $row = $this->base($organizationId)->where('o.id', $id)->first();

        return $row === null ? null : self::summary($row);
    }

    public function requireById(string $organizationId, string $id): OpportunitySummary
    {
        return $this->findById($organizationId, $id) ?? throw new OpportunityNotFound($id);
    }

    public function forLead(string $organizationId, string $leadId): array
    {
        return $this->list($this->base($organizationId)->where('o.lead_id', $leadId));
    }

    public function forCustomer(string $organizationId, string $customerId): array
    {
        return $this->list($this->base($organizationId)->where('l.converted_partner_id', $customerId));
    }

    /** @return list<OpportunitySummary> */
    private function list(Builder $query): array
    {
        return $query->orderByDesc('o.created_at')->orderByDesc('o.id')->get()
            ->map(static fn (object $row): OpportunitySummary => self::summary($row))
            ->values()
            ->all();
    }

    private function base(string $organizationId): Builder
    {
        return DB::table('crm_opportunities as o')
            ->join('crm_leads as l', function ($join): void {
                $join->on('l.id', '=', 'o.lead_id')->on('l.organization_id', '=', 'o.organization_id');
            })
            ->where('o.organization_id', $organizationId)
            ->select([
                'o.id', 'o.lead_id', 'o.title', 'o.stage', 'o.result', 'o.owner_user_id',
                'o.next_action_on', 'o.closed_at', 'o.created_at', 'l.converted_partner_id',
            ]);
    }

    public static function summary(object $row): OpportunitySummary
    {
        return new OpportunitySummary(
            id: (string) $row->id,
            leadId: (string) $row->lead_id,
            customerId: $row->converted_partner_id === null ? null : (string) $row->converted_partner_id,
            title: (string) $row->title,
            stage: (string) $row->stage,
            result: $row->result === null ? null : OpportunityResult::from((string) $row->result),
            ownerUserId: $row->owner_user_id === null ? null : (int) $row->owner_user_id,
            nextActionOn: $row->next_action_on === null ? null : Carbon::parse($row->next_action_on)->toDateString(),
            closedAt: $row->closed_at === null ? null : Carbon::parse($row->closed_at)->toIso8601ZuluString(),
        );
    }
}
