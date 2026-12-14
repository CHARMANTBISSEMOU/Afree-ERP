<?php

declare(strict_types=1);

namespace Afree\Hr\Http\Requests;

/**
 * Forme des données reçues pour modifier un département. La modification est complète (méthode PUT) :
 * le nom est toujours envoyé, la description et le responsable sont remplacés (null pour les retirer).
 */
final class UpdateDepartmentRequest extends HrFormRequest
{
    protected function permission(): string
    {
        return 'hr.department.update';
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