<?php

declare(strict_types=1);

namespace Afree\Partners\Http\Listing;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Valide les filtres et paramètres de pagination avant de lancer une liste de partenaires.
 *
 * Concepts POO / PHP utilisés :
 * - Héritage : étend `FormRequest` de Laravel et redéfinit `authorize()` et `rules()`.
 * - Encapsulation : `filters()` ne transmet au cas d'usage que les valeurs validées.
 * - Les règles `Rule::in()` bornent les valeurs à une liste autorisée.
 */
final class PartnerListRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Les permissions rôle par rôle sont vérifiées par PartnersGate.
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:120'],
            'state' => ['nullable', Rule::in(['active', 'archived', 'all'])],
            'status' => ['nullable', Rule::in(['active', 'archived', 'all'])],
            'category_id' => ['nullable', 'uuid'],
            'sort' => ['nullable', Rule::in(['name', 'reference', 'status', 'created_at'])],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    /** @return array<string, mixed> */
    public function filters(): array
    {
        return $this->validated();
    }
}
