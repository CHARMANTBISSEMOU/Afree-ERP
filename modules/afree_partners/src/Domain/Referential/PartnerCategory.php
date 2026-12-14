<?php

declare(strict_types=1);

namespace Afree\Partners\Domain\Referential;

use Afree\Partners\Database\Factories\PartnerCategoryFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Catégorie de partenaires (ex. Écoles, Grossistes) par organisation (tâche B4).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $name
 * @property bool $is_active
 * @property ?int $created_by
 * @property ?int $updated_by
 */
final class PartnerCategory extends Model
{
    /** @use HasFactory<PartnerCategoryFactory> */
    use HasFactory;

    use HasUuids;
    use SoftDeletes;

    protected $table = 'partners_categories';

    protected $guarded = ['*'];

    protected $attributes = [
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    protected static function newFactory(): PartnerCategoryFactory
    {
        return PartnerCategoryFactory::new();
    }

    /** @param Builder<self> $query */
    public function scopeForOrganization(Builder $query, string $organizationId): void
    {
        $query->where('organization_id', $organizationId);
    }

    /** @param Builder<self> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }
}
