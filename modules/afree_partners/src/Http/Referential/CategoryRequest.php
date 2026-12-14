<?php

declare(strict_types=1);

namespace Afree\Partners\Http\Referential;

use Illuminate\Foundation\Http\FormRequest;

/** Validation HTTP d'une catégorie de partenaires (tâche B4). */
final class CategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
