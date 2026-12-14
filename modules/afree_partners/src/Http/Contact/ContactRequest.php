<?php

declare(strict_types=1);

namespace Afree\Partners\Http\Contact;

use Afree\Partners\Application\Contact\ContactInput;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validation HTTP des données d'un contact partenaire (tâche B2).
 *
 * Concepts POO / PHP utilisés :
 * - FormRequest Laravel : isole la validation des entrées avant d'entrer dans le contrôleur.
 * - Méthode toInput() : convertit les données validées en DTO immuable typé.
 */
final class ContactRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'full_name' => ['required', 'string', 'max:190'],
            'job_title' => ['nullable', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:40'],
            'is_primary' => ['sometimes', 'boolean'],
        ];
    }

    public function toInput(): ContactInput
    {
        return ContactInput::fromArray($this->validated());
    }
}
