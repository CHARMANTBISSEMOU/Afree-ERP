<?php

declare(strict_types=1);

namespace Afree\Reporting\Domain\Report;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Définition d'un rapport prédéfini scopée par organisation.
 */
final class ReportDefinition extends Model
{
    use HasUuids;

    protected $table = 'reporting_report_definitions';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'organization_id',
        'code',
        'name',
        'description',
        'default_filters',
        'is_active',
    ];

    protected $casts = [
        'default_filters' => 'array',
        'is_active' => 'boolean',
    ];

    /** @param  Builder<self>  $query */
    public function scopeForOrganization(Builder $query, string $organizationId): Builder
    {
        return $query->where('organization_id', $organizationId);
    }
}
