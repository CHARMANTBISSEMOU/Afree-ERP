<?php

declare(strict_types=1);

namespace Afree\Crm\Http\Controllers;

use Afree\Crm\Application\Conversion\CustomerLink;
use Afree\Crm\Contracts\Events\LeadCreated;
use Afree\Crm\Http\Requests\StoreLeadRequest;
use Afree\Crm\Http\Requests\UpdateLeadRequest;
use Afree\Crm\Security\CrmGate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

final class LeadController
{
    public function index(Request $request, CrmGate $gate): View
    {
        $organizationId = $this->organizationId($request);
        abort_unless($gate->allows((int) $request->user()->id, $organizationId, 'crm.lead.read'), 403);

        $query = DB::table('crm_leads')
            ->leftJoin('base_users', 'base_users.id', '=', 'crm_leads.owner_user_id')
            ->where('crm_leads.organization_id', $organizationId)
            ->select('crm_leads.*', 'base_users.name as owner_name')
            ->orderByDesc('crm_leads.created_at');

        $term = $request->query('q', '');
        $term = is_string($term) ? trim($term) : '';
        if ($term !== '') {
            $query->where(function ($where) use ($term): void {
                $pattern = '%'.mb_strtolower($term).'%';
                $where->whereRaw('LOWER(crm_leads.name) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(crm_leads.contact_name) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(crm_leads.email) LIKE ?', [$pattern]);
            });
        }

        return view('crm::leads.index', [
            'leads' => $query->paginate(20)->withQueryString(),
            'canCreate' => $gate->allows((int) $request->user()->id, $organizationId, 'crm.lead.create'),
        ]);
    }

    public function create(Request $request, CrmGate $gate): View
    {
        $organizationId = $this->organizationId($request);
        abort_unless($gate->allows((int) $request->user()->id, $organizationId, 'crm.lead.create'), 403);

        return view('crm::leads.form', [
            'lead' => null,
            'title' => __('crm::crm.leads.create_title'),
            'action' => route('crm.leads.store'),
            'members' => $this->members($organizationId),
        ]);
    }

    public function store(StoreLeadRequest $request): Response
    {
        $data = $request->validated();
        $organizationId = $this->organizationId($request);
        $id = (string) Str::uuid();
        $now = now();

        DB::table('crm_leads')->insert([
            'id' => $id,
            'organization_id' => $organizationId,
            'name' => $data['name'],
            'contact_name' => $data['contact_name'] ?? null,
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
            'whatsapp_phone' => $data['whatsapp_phone'] ?? null,
            'need' => $data['need'] ?? null,
            'source' => $data['source'] ?? null,
            'owner_user_id' => array_key_exists('owner_user_id', $data) ? $data['owner_user_id'] : $request->user()->id,
            'status' => $data['status'],
            'created_by' => $request->user()->id,
            'updated_by' => $request->user()->id,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $owner = array_key_exists('owner_user_id', $data) ? $data['owner_user_id'] : $request->user()->id;
        event(new LeadCreated($organizationId, $id, $data['status'], $owner === null ? null : (int) $owner, (int) $request->user()->id, (string) Str::uuid7()));

        return redirect()->route('crm.leads.show', $id)->with('module_status', __('crm::crm.leads.created'));
    }

    public function show(Request $request, CrmGate $gate, string $lead): View
    {
        $organizationId = $this->organizationId($request);
        abort_unless($gate->allows((int) $request->user()->id, $organizationId, 'crm.lead.read'), 403);
        $record = $this->find($organizationId, $lead);
        $ownerName = $record->owner_user_id === null
            ? null
            : DB::table('base_users')->where('id', $record->owner_user_id)->value('name');

        return view('crm::leads.show', [
            'lead' => $record,
            'ownerName' => $ownerName,
            'canUpdate' => $gate->allows((int) $request->user()->id, $organizationId, 'crm.lead.update'),
            'canReadOpportunities' => $gate->allows((int) $request->user()->id, $organizationId, 'crm.opportunity.read'),
            'canConvert' => $gate->allows((int) $request->user()->id, $organizationId, 'crm.lead.convert'),
            'canScheduleFollowup' => $gate->allows((int) $request->user()->id, $organizationId, 'crm.followup.schedule'),
            'canUpdateEmailOpposition' => app(\Afree\Base\Tenancy\OrganizationContext::class)
                ->permits((int) $request->user()->id, $organizationId, 'crm.lead.update'),
            'customerUrl' => $record->converted_partner_id === null ? null : CustomerLink::forViewer((int) $request->user()->id, $organizationId, (string) $record->converted_partner_id),
        ]);
    }

    public function edit(Request $request, CrmGate $gate, string $lead): View
    {
        $organizationId = $this->organizationId($request);
        abort_unless($gate->allows((int) $request->user()->id, $organizationId, 'crm.lead.update'), 403);

        return view('crm::leads.form', [
            'lead' => $this->find($organizationId, $lead),
            'title' => __('crm::crm.leads.edit_title'),
            'action' => route('crm.leads.update', $lead),
            'members' => $this->members($organizationId),
        ]);
    }

    public function update(UpdateLeadRequest $request, string $lead): Response
    {
        $organizationId = $this->organizationId($request);
        $current = $this->find($organizationId, $lead);
        $data = $request->validated();
        // Un prospect converti reste « converti » : son lien client et son historique ne se défont pas par le formulaire.
        if ($current->converted_partner_id !== null) {
            $data['status'] = 'converted';
        }

        DB::table('crm_leads')->where('organization_id', $organizationId)->where('id', $lead)->update([
            'name' => $data['name'],
            'contact_name' => $data['contact_name'] ?? null,
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
            'whatsapp_phone' => $data['whatsapp_phone'] ?? null,
            'need' => $data['need'] ?? null,
            'source' => $data['source'] ?? null,
            'owner_user_id' => array_key_exists('owner_user_id', $data) ? $data['owner_user_id'] : $request->user()->id,
            'status' => $data['status'],
            'updated_by' => $request->user()->id,
            'updated_at' => now(),
        ]);

        return redirect()->route('crm.leads.show', $lead)->with('module_status', __('crm::crm.leads.updated_message'));
    }

    public function updateEmailOpposition(Request $request, string $lead): Response
    {
        $organizationId = $this->organizationId($request);
        $this->find($organizationId, $lead);
        $data = $request->validate(['email_followup_opted_out' => ['required', 'boolean']]);
        $opposed = (bool) $data['email_followup_opted_out'];

        DB::transaction(function () use ($request, $organizationId, $lead, $opposed): void {
            DB::table('crm_leads')->where('organization_id', $organizationId)->where('id', $lead)->update([
                'email_followup_opted_out' => $opposed,
                'updated_by' => $request->user()->id,
                'updated_at' => now(),
            ]);

            if ($opposed) {
                DB::table('crm_scheduled_followups')->where('organization_id', $organizationId)
                    ->where('lead_id', $lead)->where('status', 'scheduled')->update([
                        'status' => 'cancelled',
                        'cancelled_by' => $request->user()->id,
                        'cancelled_at' => now('UTC'),
                        'updated_at' => now('UTC'),
                        'last_error' => 'Le prospect s’oppose aux relances e-mail.',
                    ]);
            }
        });

        return redirect()->route('crm.leads.show', $lead)->with('module_status', 'Opposition à la relance e-mail mise à jour.');
    }

    private function find(string $organizationId, string $id): object
    {
        return DB::table('crm_leads')
            ->where('organization_id', $organizationId)
            ->where('id', $id)
            ->firstOrFail();
    }

    /** @return list<object> */
    private function members(string $organizationId): array
    {
        return DB::table('base_memberships')
            ->join('base_users', 'base_users.id', '=', 'base_memberships.user_id')
            ->where('base_memberships.organization_id', $organizationId)
            ->where('base_memberships.active', true)
            ->orderBy('base_users.name')
            ->get(['base_users.id', 'base_users.name'])
            ->all();
    }

    private function organizationId(Request $request): string
    {
        $organizationId = $request->attributes->get('organization_id');
        abort_unless(is_string($organizationId), 403);

        return $organizationId;
    }
}
