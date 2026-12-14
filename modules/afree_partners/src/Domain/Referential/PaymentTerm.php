<?php

declare(strict_types=1);

namespace Afree\Partners\Domain\Referential;

use Afree\Partners\Contracts\Dto\PaymentTermSummary;
use Afree\Partners\Database\Factories\PaymentTermFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Condition de paiement par organisation (ex. Comptant, 30 jours, 60 jours) (tâche B4).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $code
 * @property string $label
 * @property int $days
 * @property bool $is_active
 * @property ?int $created_by
 * @property ?int $updated_by
 */
final class PaymentTerm extends Model
{
    /** @use HasFactory<PaymentTermFactory> */
    use HasFactory;

    use HasUuids;
    use SoftDeletes;

    protected $table = 'partners_payment_terms';

    protected $guarded = ['*'];

    protected $attributes = [
        'days' => 0,
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'days' => 'integer',
            'is_active' => 'boolean',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    protected static function newFactory(): PaymentTermFactory
    {
        return PaymentTermFactory::new();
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

    public function toSummary(): PaymentTermSummary
    {
        return new PaymentTermSummary(
            id: $this->id,
            code: $this->code,
            label: $this->label,
            days: $this->days,
        );
    }
}
