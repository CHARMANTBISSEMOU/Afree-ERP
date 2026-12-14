<?php

declare(strict_types=1);

namespace Afree\Hr\Http\Resources;

use Afree\Hr\Contracts\Dto\DepartmentSummary;
use Afree\Hr\Domain\Department;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Concepts POO / PHP utilisés :
 * - Patron adaptateur : transforme un département en tableau JSON stable ; changer une colonne
 *   ne casse pas le contrat de l'API.
 * - instanceof : la même réponse sert pour l'entité du domaine et pour le résumé du contrat.
 * - Opérateur nullsafe (?->) : renvoie null au lieu d'une erreur si la date est vide.
 *
 * Réponse JSON d'un département.
 */
final class DepartmentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $department = $this->resource;

        if ($department instanceof Department) {
            return [
                'id' => $department->id(),
                'name' => $department->name(),
                'description' => $department->description(),
                'manager_user_id' => $department->managerUserId(),
                'deleted' => $department->isDeleted(),
                'deleted_at' => $department->deletedAt()?->format('Y-m-d\TH:i:s.u\Z'),
            ];
        }

        /** @var DepartmentSummary $department */
        return [
            'id' => $department->id,
            'name' => $department->name,
            'description' => $department->description,
            'manager_user_id' => $department->managerUserId,
            'deleted' => $department->deleted,
            'deleted_at' => null,
        ];
    }
}