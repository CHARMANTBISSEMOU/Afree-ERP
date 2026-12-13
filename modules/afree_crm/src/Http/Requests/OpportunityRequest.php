<?php

declare(strict_types=1);

namespace Afree\Crm\Http\Requests;

use Afree\Crm\Security\CrmGate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class OpportunityRequest extends FormRequest
{
    public const STAGES = ['new', 'qualified', 'proposal', 'negotiation'];

    public const RESULTS = ['won', 'lost'];

    public function authorize(CrmGate $gate): bool
    {
        $organizationId = $this->attributes->get('organization_id');
        $permission = $this->isMethod('post') ? 'crm.opportunity.create' : 'crm.opportunity.update';

        return is_string($organizationId)
            && $gate->allows((int) $this->user()->id, $organizationId, $permission);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $organizationId = (string) $this->attributes->get('organization_id');

        $rules = [
            'title' => ['required', 'string', 'max:190'],
            'stage' => ['required', Rule::in(self::STAGES)],
            'next_action' => ['nullable', 'string', 'max:190'],
            'next_action_on' => ['nullable', 'date_format:Y-m-d'],
            'owner_user_id' => [
                'nullable',
                'integer',
                Rule::exists('base_memberships', 'user_id')
                    ->where('organization_id', $organizationId)
                    ->where('active', true),
            ],
            'result' => ['nullable', Rule::in(self::RESULTS)],
        ];

        // Le prospect se choisit à la création et ne change plus ensuite.
        if ($this->isMethod('post')) {
            $rules['lead_id'] = [
                'required',
                'uuid',
                Rule::exists('crm_leads', 'id')
                    ->where('organization_id', $organizationId)
                    ->whereNot('status', 'disqualified'),
            ];
        }

        return $rules;
    }
}
