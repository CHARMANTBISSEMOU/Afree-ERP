<?php

declare(strict_types=1);

namespace Afree\Hr\Infrastructure\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Concepts POO / PHP utilisés :
 * - Héritage : la classe étend Model, qui sait lire et écrire une ligne de table.
 * - Trait HasUuids : du code réutilisable, copié dans la classe, qui fabrique les identifiants uuid.
 * - $guarded = ['*'] : on ne peut pas remplir le modèle d'un seul coup avec un tableau ;
 *   le dépôt remplit les champs explicitement.
 * - Scope (scopeForOrganization) : un filtre réutilisable, appelé par forOrganization().
 *
 * Ligne de la table hr_departments. Ce modèle reste dans la couche Infrastructure :
 * le reste du module et les autres modules n'utilisent que l'entité Department et le résumé du contrat.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $name
 * @property ?string $description
 * @property ?int $manager_user_id
 * @property ?\Carbon\CarbonImmutable $deleted_at
 */
final class DepartmentRecord extends Model
{
    use HasUuids;

    protected $table = 'hr_departments';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'manager_user_id' => 'integer',
            'deleted_at' => 'immutable_datetime',
        ];
    }

    public function scopeForOrganization(Builder $query, string $organizationId): void
    {
        $query->where('organization_id', $organizationId);
    }
}