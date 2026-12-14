<?php

declare(strict_types=1);

namespace Afree\Hr\Http\Resources;

use Afree\Hr\Contracts\Dto\TeamSummary;
use Afree\Hr\Domain\Team;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Concepts POO / PHP utilisés :
 * - Patron adaptateur : transforme une équipe en tableau JSON stable ; changer une colonne
 *   ne casse pas le contrat de l'API.
 * - instanceof : la même réponse sert pour l'entité du domaine et pour le résumé du contrat.
 *
 * Réponse JSON d'une équipe.
 */
final class TeamResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $team = $this->resource;

        if ($team instanceof Team) {
            return [
                'id' => $team->id(),
                'department_id' => $team->departmentId(),
                'name' => $team->name(),
                'description' => $team->description(),
                'lead_user_id' => $team->leadUserId(),
            ];
        }

        /** @var TeamSummary $team */
        return [
            'id' => $team->id,
            'department_id' => $team->departmentId,
            'name' => $team->name,
            'description' => $team->description,
            'lead_user_id' => $team->leadUserId,
        ];
    }
}
