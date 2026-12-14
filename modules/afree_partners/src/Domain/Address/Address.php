<?php

declare(strict_types=1);

namespace Afree\Partners\Domain\Address;

use Afree\Partners\Contracts\Dto\AddressSummary;
use Afree\Partners\Database\Factories\AddressFactory;
use Afree\Partners\Domain\Partner\Partner;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Adresse de facturation ou de livraison d'un partenaire (tâche B3).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $partner_id
 * @property AddressType $type
 * @property string $line1
 * @property ?string $line2
 * @property string $city
 * @property ?string $region
 * @property ?string $postal_code
 * @property string $country
 * @property bool $is_default
 * @property ?int $created_by
 * @property ?int $updated_by
 *
 * Concepts POO / PHP utilisés :
 * - Modèle Eloquent interne avec cast vers l'enum AddressType et méthode de conversion vers le DTO public AddressSummary.
 * - Scopes locaux forOrganization / forPartner / ofType pour factoriser les filtres sécurisés.
 */
final class Address extends Model
{
    /** @use HasFactory<AddressFactory> */
    use HasFactory;

    use HasUuids;
    use SoftDeletes;

    protected $table = 'partners_addresses';

    protected $guarded = ['*'];

    protected $attributes = [
        'type' => 'billing',
        'is_default' => false,
    ];

    protected function casts(): array
    {
        return [
            'type' => AddressType::class,
            'is_default' => 'boolean',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    protected static function newFactory(): AddressFactory
    {
        return AddressFactory::new();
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

    /** @param Builder<self> $query */
    public function scopeOfType(Builder $query, AddressType $type): void
    {
        $query->where('type', $type->value);
    }

    public function toSummary(): AddressSummary
    {
        return new AddressSummary(
            line1: $this->line1,
            line2: $this->line2,
            city: $this->city,
            region: $this->region,
            postalCode: $this->postal_code,
            country: $this->country,
        );
    }
}
