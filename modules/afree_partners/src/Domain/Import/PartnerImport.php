<?php

declare(strict_types=1);

namespace Afree\Partners\Domain\Import;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Journal d'un import CSV (table partners_imports).
 *
 * @property string $id
 * @property string $organization_id
 * @property int $user_id
 * @property string $file_name
 * @property int $total_rows
 * @property int $created_rows
 * @property int $skipped_rows
 * @property int $failed_rows
 * @property string $status
 *
 * Concepts POO / PHP utilisés :
 * - Modèle Eloquent (Active Record) : un objet = une ligne de la table ; save() l'écrit.
 * - Trait HasUuids : identifiant UUID généré à la création.
 * - $guarded = ['*'] : aucune affectation de masse ; les champs sont remplis un par un par ImportJournal.
 * - Constantes de classe (PREVIEWED, COMPLETED) : les deux états ont un nom unique.
 * - Scope local (scopeForOrganization) : filtre multi-entreprise réutilisable.
 */
final class PartnerImport extends Model
{
    use HasUuids;

    public const PREVIEWED = 'previewed';

    public const COMPLETED = 'completed';

    protected $table = 'partners_imports';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'total_rows' => 'integer',
            'created_rows' => 'integer',
            'skipped_rows' => 'integer',
            'failed_rows' => 'integer',
        ];
    }

    /** @param Builder<self> $query */
    public function scopeForOrganization(Builder $query, string $organizationId): void
    {
        $query->where('organization_id', $organizationId);
    }
}
