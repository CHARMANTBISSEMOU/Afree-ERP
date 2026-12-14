<?php

declare(strict_types=1);

namespace Afree\Crm\Http\Requests;

use Afree\Crm\Security\CrmGate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

abstract class LeadRequest extends FormRequest
{
    abstract protected function permission(): string;

    public function authorize(CrmGate $gate): bool
    {
        $organizationId = $this->attributes->get('organization_id');

        return is_string($organizationId)
            && $gate->allows((int) $this->user()->id, $organizationId, $this->permission());
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];
        if (is_string($email = $this->input('email'))) {
            $normalized['email'] = strtolower(trim($email)) ?: null;
        }
        foreach (['phone', 'whatsapp_phone'] as $field) {
            if (is_string($value = $this->input($field))) {
                $normalized[$field] = $this->normalizePhone($value);
            }
        }
        if ($normalized !== []) {
            $this->merge($normalized);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $organizationId = (string) $this->attributes->get('organization_id');

        return [
            'name' => ['required', 'string', 'max:190'],
            'contact_name' => ['nullable', 'string', 'max:190'],
            'email' => ['nullable', 'string', 'email:rfc', 'max:190'],
            'phone' => ['nullable', 'string', 'max:40', 'regex:/^\\+?[0-9][0-9\\s().-]{5,24}$/'],
            'whatsapp_phone' => ['nullable', 'string', 'max:40', 'regex:/^\\+?[0-9][0-9\\s().-]{5,24}$/'],
            'need' => ['nullable', 'string', 'max:5000'],
            'source' => ['nullable', 'string', 'max:120'],
            'owner_user_id' => [
                'nullable',
                'integer',
                Rule::exists('base_memberships', 'user_id')
                    ->where('organization_id', $organizationId)
                    ->where('active', true),
            ],
            'status' => ['required', Rule::in(['new', 'contacted', 'qualified', 'disqualified'])],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'name.required' => 'Le nom du prospect ou de son organisation est obligatoire.',
            'email.email' => 'Saisissez une adresse e-mail valide.',
            'phone.regex' => 'Saisissez un numéro de téléphone valide.',
            'whatsapp_phone.regex' => 'Saisissez un numéro WhatsApp valide.',
            'owner_user_id.exists' => 'Le responsable doit appartenir à l’organisation active.',
            'status.in' => 'Choisissez un état de prospect valide.',
        ];
    }

    private function normalizePhone(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        // Retire seulement les séparateurs usuels ; les caractères invalides restent
        // présents pour que la validation les refuse au lieu de les effacer.
        return preg_replace('/[\\s().-]+/u', '', $value) ?: $value;
    }
}
