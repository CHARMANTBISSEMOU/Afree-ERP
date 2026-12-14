<?php

declare(strict_types=1);

namespace Afree\Hr\Http\Requests;

/**
 * Forme des données reçues pour créer un département. Les règles du métier
 * (nom déjà pris, par exemple) restent dans le service : ici, on ne vérifie que la forme.
 */
final class StoreDepartmentRequest extends HrFormRequest
{
    protected function permission(): string
    {
        return 'hr.department.create';
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:5000'],
            'manager_user_id' => ['nullable', 'integer', 'min:1'],
        ];
    }
}