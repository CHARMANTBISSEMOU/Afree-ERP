<?php

declare(strict_types=1);

namespace Afree\Hr\Http\Requests;

/**
 * Forme des données reçues pour ajouter un membre à une équipe : seul l'identifiant de l'utilisateur
 * est attendu. Le service vérifie que l'utilisateur existe dans l'organisation et qu'il n'est pas déjà membre.
 */
final class AddTeamMemberRequest extends HrFormRequest
{
    protected function permission(): string
    {
        return 'hr.team_member.add';
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'user_id' => ['required', 'integer', 'min:1'],
        ];
    }
}