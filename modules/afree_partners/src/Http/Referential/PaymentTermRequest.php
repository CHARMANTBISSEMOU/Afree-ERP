<?php

declare(strict_types=1);

namespace Afree\Partners\Http\Referential;

use Illuminate\Foundation\Http\FormRequest;

/** Validation HTTP d'une condition de paiement (tâche B4). */
final class PaymentTermRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:32', 'regex:/^[A-Za-z0-9_-]+$/'],
            'label' => ['required', 'string', 'max:120'],
            'days' => ['required', 'integer', 'min:0', 'max:3650'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
