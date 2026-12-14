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
 * Ligne de la table hr_teams. Ce modèle reste dans la couche Infrastructure :
 * le reste du module n'utilise que l'entité Team.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $department_id
 * @property string $name
 * @property ?string $description
 * @property ?int $lead_user_id
 */
final class TeamRecord extends Model
{
    use HasUuids;

    protected $table = 'hr_teams';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'lead_user_id' => 'integer',
        ];
    }

    public function scopeForOrganization(Builder $query, string $organizationId): void
    {
        $query->where('organization_id', $organizationId);
    }
}