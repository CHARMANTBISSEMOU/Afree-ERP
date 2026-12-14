<?php

declare(strict_types=1);

namespace Afree\Hr\Http\Requests;

/**
 * Forme des données reçues pour créer une équipe. Une équipe appartient toujours à un département :
 * department_id est obligatoire. L'existence du département est vérifiée par le service.
 */
final class StoreTeamRequest extends HrFormRequest
{
    protected function permission(): string
    {
        return 'hr.team.create';
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'department_id' => ['required', 'string', 'uuid'],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:5000'],
            'lead_user_id' => ['nullable', 'integer', 'min:1'],
        ];
    }
}