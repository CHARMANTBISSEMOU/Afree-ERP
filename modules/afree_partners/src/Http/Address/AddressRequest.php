<?php

declare(strict_types=1);

namespace Afree\Partners\Http\Address;

use Afree\Partners\Application\Address\AddressInput;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validation HTTP d'une adresse partenaire avec contrôle du code pays ISO 2 lettres (tâche B3).
 */
final class AddressRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'type' => ['required', 'string', 'in:billing,shipping'],
            'line1' => ['required', 'string', 'max:190'],
            'line2' => ['nullable', 'string', 'max:190'],
            'city' => ['required', 'string', 'max:120'],
            'region' => ['nullable', 'string', 'max:120'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'country' => ['required', 'string', 'regex:/^[A-Za-z]{2}$/'],
            'is_default' => ['sometimes', 'boolean'],
        ];
    }

    public function toInput(): AddressInput
    {
        return AddressInput::fromArray($this->validated());
    }
}
