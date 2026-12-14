<?php

declare(strict_types=1);

namespace Afree\Hr\Http\Requests;

/**
 * Forme des données reçues pour modifier une équipe. La modification est complète (méthode PUT) :
 * le département et le nom sont toujours envoyés, la description et le responsable sont remplacés
 * (null pour les retirer).
 */
final class UpdateTeamRequest extends HrFormRequest
{
    protected function permission(): string
    {
        return 'hr.team.update';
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