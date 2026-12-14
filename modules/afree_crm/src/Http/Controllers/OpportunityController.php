<?php

declare(strict_types=1);

namespace Afree\Crm\Http\Controllers;

use Afree\Crm\Application\Opportunities\OpportunityOutcomeEvents;
use Afree\Crm\Http\Requests\ActivityRequest;
use Afree\Crm\Http\Requests\OpportunityRequest;
use Afree\Crm\Security\CrmGate;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

final class OpportunityController
{
    public function index(Request $request, CrmGate $gate): View
    {
        $organizationId = $this->authorizeFor($request, $gate, 'crm.opportunity.read');
        $query = $this->query($organizationId)->orderByDesc('crm_opportunities.created_at');

        $state = $request->query('etat');
        if ($state === 'open') {
            $query->whereNull('crm_opportunities.result');
        } elseif (in_array($state, OpportunityRequest::RESULTS, true)) {
            $query->where('crm_opportunities.result', $state);
        }
        $lead = $request->query('prospect');
        if (is_string($lead) && Str::isUuid($lead)) {
            $query->where('crm_opportunities.lead_id', $lead);
        }

        return view('crm::opportunities.index', [
            'opportunities' => $query->paginate(20)->withQueryString(),
            'canCreate' => $gate->allows((int) $request->user()->id, $organizationId, 'crm.opportunity.create'),
        ]);
    }

    public function create(Request $request, CrmGate $gate): View
    {
        $organizationId = $this->authorizeFor($request, $gate, 'crm.opportunity.create');

        return $this->form($organizationId, null);
    }

    public function edit(Request $request, CrmGate $gate, string $opportunity): View
    {
        $organizationId = $this->authorizeFor($request, $gate, 'crm.opportunity.update');

        return $this->form($organizationId, $this->find($organizationId, $opportunity));
    }

    public function store(OpportunityRequest $request): Response
    {
        $data = $request->validated();
        $id = (string) Str::uuid();
        $now = now();
        $result = $data['result'] ?? null;

        DB::table('crm_opportunities')->insert([
            ...$this->values($data),
            'id' => $id,
            'organization_id' => $this->organizationId($request),
            'lead_id' => $data['lead_id'],
            'closed_at' => $result === null ? null : $now,
            'created_by' => $request->user()->id,
            'updated_by' => $request->user()->id,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        OpportunityOutcomeEvents::afterChange($this->organizationId($request), $id, null, $result, (int) $request->user()->id);

        return redirect()->route('crm.opportunities.show', $id)->with('module_status', __('crm::crm.opportunities.created'));
    }

    public function update(OpportunityRequest $request, string $opportunity): Response
    {
        $data = $request->validated();
        $organizationId = $this->organizationId($request);
        $current = $this->find($organizationId, $opportunity);
        $result = $data['result'] ?? null;

        DB::table('crm_opportunities')->where('organization_id', $organizationId)->where('id', $opportunity)->update([
            ...$this->values($data),
            // La date de clôture reste celle de la première clôture tant que le résultat ne change pas.
            'closed_at' => $result === null ? null : ($result === $current->result ? $current->closed_at : now()),
            'updated_by' => $request->user()->id,
            'updated_at' => now(),
        ]);
        OpportunityOutcomeEvents::afterChange($organizationId, $opportunity, $current->result, $result, (int) $request->user()->id);

        return redirect()->route('crm.opportunities.show', $opportunity)->with('module_status', __('crm::crm.opportunities.updated'));
    }

    public function show(Request $request, CrmGate $gate, string $opportunity): View
    {
        $organizationId = $this->authorizeFor($request, $gate, 'crm.opportunity.read');
        $userId = (int) $request->user()->id;

        return view('crm::opportunities.show', [
            'opportunity' => $this->find($organizationId, $opportunity),
            'activities' => DB::table('crm_activities')
                ->leftJoin('base_users', 'base_users.id', '=', 'crm_activities.created_by')
                ->where('crm_activities.organization_id', $organizationId)
                ->where('crm_activities.opportunity_id', $opportunity)
                ->orderByDesc('crm_activities.occurred_at')
                ->orderByDesc('crm_activities.created_at')
                ->get(['crm_activities.*', 'base_users.name as author_name']),
            'canUpdate' => $gate->allows($userId, $organizationId, 'crm.opportunity.update'),
            'canAddActivity' => $gate->allows($userId, $organizationId, 'crm.activity.manage'),
        ]);
    }

    public function addActivity(ActivityRequest $request, string $opportunity): Response
    {
        $organizationId = $this->organizationId($request);
        $this->find($organizationId, $opportunity);
        $data = $request->validated();
        $now = now();

        DB::table('crm_activities')->insert([
            'id' => (string) Str::uuid(),
            'organization_id' => $organizationId,
            'opportunity_id' => $opportunity,
            'type' => $data['type'],
            'content' => $data['content'],
            'occurred_at' => Carbon::parse($data['occurred_at']),
            'created_by' => $request->user()->id,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return redirect()->route('crm.opportunities.show', $opportunity)->with('module_status', __('crm::crm.activities.created'));
    }

    private function form(string $organizationId, ?object $opportunity): View
    {
        return view('crm::opportunities.form', [
            'opportunity' => $opportunity,
            'leads' => DB::table('crm_leads')
                ->where('organization_id', $organizationId)
                ->where('status', '!=', 'disqualified')
                ->orderBy('name')
                ->get(['id', 'name']),
            'members' => DB::table('base_memberships')
                ->join('base_users', 'base_users.id', '=', 'base_memberships.user_id')
                ->where('base_memberships.organization_id', $organizationId)
                ->where('base_memberships.active', true)
                ->orderBy('base_users.name')
                ->get(['base_users.id', 'base_users.name']),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function values(array $data): array
    {
        return [
            'title' => $data['title'],
            'stage' => $data['stage'],
            'next_action' => $data['next_action'] ?? null,
            'next_action_on' => $data['next_action_on'] ?? null,
            'owner_user_id' => $data['owner_user_id'] ?? null,
            'result' => $data['result'] ?? null,
        ];
    }

    private function query(string $organizationId): \Illuminate\Database\Query\Builder
    {
        return DB::table('crm_opportunities')
            ->join('crm_leads', function ($join): void {
                $join->on('crm_leads.id', '=', 'crm_opportunities.lead_id')
                    ->on('crm_leads.organization_id', '=', 'crm_opportunities.organization_id');
            })
            ->leftJoin('base_users', 'base_users.id', '=', 'crm_opportunities.owner_user_id')
            ->where('crm_opportunities.organization_id', $organizationId)
            ->select('crm_opportunities.*', 'crm_leads.name as lead_name', 'base_users.name as owner_name');
    }

    private function find(string $organizationId, string $id): object
    {
        return $this->query($organizationId)->where('crm_opportunities.id', $id)->firstOrFail();
    }

    private function authorizeFor(Request $request, CrmGate $gate, string $permission): string
    {
        $organizationId = $this->organizationId($request);
        abort_unless($gate->allows((int) $request->user()->id, $organizationId, $permission), 403);

        return $organizationId;
    }

    private function organizationId(Request $request): string
    {
        $organizationId = $request->attributes->get('organization_id');
        abort_unless(is_string($organizationId), 403);

        return $organizationId;
    }
}
