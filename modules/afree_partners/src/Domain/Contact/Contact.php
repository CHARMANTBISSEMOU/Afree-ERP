<?php

declare(strict_types=1);

namespace Afree\Partners\Domain\Contact;

use Afree\Partners\Database\Factories\ContactFactory;
use Afree\Partners\Domain\Partner\Partner;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Contact rattaché à un partenaire (tâche B2).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $partner_id
 * @property string $full_name
 * @property ?string $job_title
 * @property ?string $email
 * @property ?string $phone
 * @property bool $is_primary
 * @property ?int $created_by
 * @property ?int $updated_by
 *
 * Concepts POO / PHP utilisés :
 * - Modèle Eloquent interne au module : jamais exposé directement aux autres modules.
 * - Traits (HasUuids, HasFactory, SoftDeletes) : identifiant UUID v7, fabrique de test et suppression logique.
 * - Relation BelongsTo : associe chaque contact à sa fiche partenaire parente.
 * - Scopes locaux (forOrganization, forPartner) : imposent l'isolation multi-organisation sur chaque requête.
 */
final class Contact extends Model
{
    /** @use HasFactory<ContactFactory> */
    use HasFactory;

    use HasUuids;
    use SoftDeletes;

    protected $table = 'partners_contacts';

    /** Aucune affectation de masse : les cas d'usage remplissent les propriétés explicitement. */
    protected $guarded = ['*'];

    protected $attributes = [
        'is_primary' => false,
    ];

    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    protected static function newFactory(): ContactFactory
    {
        return ContactFactory::new();
    }

    /** @return BelongsTo<Partner, $this> */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'partner_id');
    }

    /** @param Builder<self> $query */
    public function scopeForOrganization(Builder $query, string $organizationId): void
    {
        $query->where('organization_id', $organizationId);
    }

    /** @param Builder<self> $query */
    public function scopeForPartner(Builder $query, string $partnerId): void
    {
        $query->where('partner_id', $partnerId);
    }
}
