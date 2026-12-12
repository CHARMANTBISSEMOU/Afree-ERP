<?php

declare(strict_types=1);

namespace Afree\Partners\Domain\Partner;

use Afree\Partners\Database\Factories\PartnerFactory;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Fiche partenaire : un tiers client, fournisseur ou les deux (ADR 0001).
 *
 * Toujours chercher une fiche dans l'organisation courante :
 * Partner::query()->forOrganization($org)->findOrFail($id).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $reference
 * @property PartnerKind $kind
 * @property string $name
 * @property ?string $trade_name
 * @property bool $is_customer
 * @property bool $is_supplier
 * @property ?string $tax_id
 * @property ?string $email
 * @property ?string $phone
 * @property ?string $website
 * @property ?string $category_id
 * @property ?string $payment_term_id
 * @property ?int $sales_rep_user_id
 * @property ?string $notes
 * @property PartnerStatus $status
 * @property ?CarbonImmutable $archived_at
 * @property ?int $created_by
 * @property ?int $updated_by
 *
 * Concepts POO / PHP utilisés :
 * - Modèle Eloquent (patron Active Record) : un objet = une ligne de partners_partners ; save() écrit la ligne.
 * - Traits (use HasUuids, HasFactory) : du code réutilisable « copié » dans la classe ; PHP n'a pas d'héritage multiple, les traits le remplacent.
 * - HasUuids génère un identifiant UUID v7 (ordonné dans le temps) à la création.
 * - Casts : conversion automatique entre colonne et type PHP (chaîne 'active' <-> enum PartnerStatus::Active, 0/1 <-> bool).
 * - Scope local (scopeForOrganization) : méthode appelée ->forOrganization($org) sur une requête ; elle factorise le filtre multi-entreprise.
 * - $guarded = ['*'] : aucune affectation de masse, pour qu'un champ envoyé par un formulaire ne puisse pas écrire organization_id ou status.
 * - Annotations @property : documentation lue par l'éditeur et PHPStan, car les colonnes sont des propriétés « magiques » (__get).
 */
final class Partner extends Model
{
    /** @use HasFactory<PartnerFactory> */
    use HasFactory;

    use HasUuids;

    protected $table = 'partners_partners';

    /** Aucune affectation de masse : les cas d'usage remplissent les champs un par un. */
    protected $guarded = ['*'];

    protected $attributes = [
        'kind' => 'company',
        'status' => 'active',
        'is_customer' => false,
        'is_supplier' => false,
    ];

    protected function casts(): array
    {
        return [
            'kind' => PartnerKind::class,
            'status' => PartnerStatus::class,
            'is_customer' => 'boolean',
            'is_supplier' => 'boolean',
            'sales_rep_user_id' => 'integer',
            'created_by' => 'integer',
            'updated_by' => 'integer',
            'archived_at' => 'immutable_datetime',
        ];
    }

    protected static function newFactory(): PartnerFactory
    {
        return PartnerFactory::new();
    }

    /** @param Builder<self> $query */
    public function scopeForOrganization(Builder $query, string $organizationId): void
    {
        $query->where('organization_id', $organizationId);
    }

    /** @return list<string> rôles portés : 'customer', 'supplier' */
    public function roles(): array
    {
        return PartnerRules::roles($this->is_customer, $this->is_supplier);
    }

    public function isArchived(): bool
    {
        return $this->status === PartnerStatus::Archived;
    }
}
