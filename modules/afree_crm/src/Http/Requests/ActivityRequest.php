<?php

declare(strict_types=1);

namespace Afree\Crm\Http\Requests;

use Afree\Crm\Security\CrmGate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ActivityRequest extends FormRequest
{
    public const TYPES = ['call', 'note', 'meeting', 'follow_up'];

    public function authorize(CrmGate $gate): bool
    {
        $organizationId = $this->attributes->get('organization_id');

        return is_string($organizationId)
            && $gate->allows((int) $this->user()->id, $organizationId, 'crm.activity.manage');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(self::TYPES)],
            'content' => ['required', 'string', 'max:5000'],
            // Marge d'un jour : l'heure saisie est locale, le serveur peut être en UTC.
            'occurred_at' => ['required', 'date', 'before_or_equal:'.now()->addDay()->toDateTimeString()],
        ];
    }
}
