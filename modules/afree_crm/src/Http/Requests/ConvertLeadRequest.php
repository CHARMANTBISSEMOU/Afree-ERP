<?php

declare(strict_types=1);

namespace Afree\Crm\Http\Requests;

use Afree\Crm\Application\Conversion\ConversionDecision;
use Afree\Crm\Application\Conversion\ConversionMode;
use Afree\Crm\Security\CrmGate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Choix du commercial : créer le client, ou rattacher une fiche client existante. */
final class ConvertLeadRequest extends FormRequest
{
    public function authorize(CrmGate $gate): bool
    {
        $organizationId = $this->attributes->get('organization_id');

        return is_string($organizationId)
            && $gate->allows((int) $this->user()->id, $organizationId, 'crm.lead.convert');
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['mode' => $this->input('mode', ConversionMode::Create->value)]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'mode' => ['required', Rule::enum(ConversionMode::class)],
            'partner_id' => ['required_if:mode,existing', 'nullable', 'uuid'],
            'kind' => ['nullable', Rule::in(['company', 'individual'])],
            'tax_id' => ['nullable', 'string', 'max:50'],
        ];
    }

    public function decision(): ConversionDecision
    {
        $data = $this->validated();

        return ConversionMode::from($data['mode']) === ConversionMode::UseExisting
            ? ConversionDecision::useExisting((string) $data['partner_id'])
            : ConversionDecision::create($data['kind'] ?? 'company', $data['tax_id'] ?? null);
    }
}
