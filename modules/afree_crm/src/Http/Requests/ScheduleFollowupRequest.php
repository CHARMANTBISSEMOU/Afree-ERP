<?php

declare(strict_types=1);

namespace Afree\Crm\Http\Requests;

use Afree\Crm\Security\CrmGate;
use Illuminate\Foundation\Http\FormRequest;

final class ScheduleFollowupRequest extends FormRequest
{
    public function authorize(CrmGate $gate): bool
    {
        $organizationId = $this->attributes->get('organization_id');

        return is_string($organizationId)
            && $gate->allows((int) $this->user()->id, $organizationId, 'crm.followup.schedule');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'subject' => ['required', 'string', 'max:190'],
            'body' => ['required', 'string', 'max:5000'],
            'scheduled_at' => ['required', 'date'],
            'timezone' => ['nullable', 'timezone:all'],
            'confirmed' => ['required', 'accepted'],
            'send_key' => ['required', 'string', 'max:100', 'regex:/\A[A-Za-z0-9._:-]+\z/'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'confirmed.accepted' => 'Vous devez confirmer l’envoi avant de programmer la relance.',
        ];
    }
}
