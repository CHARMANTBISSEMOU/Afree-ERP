<?php

declare(strict_types=1);

namespace Afree\Reporting\Domain\Report;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Trace d'une exécution ou d'un export de rapport (paramètres techniques uniquement).
 */
final class ReportRun extends Model
{
    use HasUuids;

    protected $table = 'reporting_report_runs';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'organization_id',
        'definition_id',
        'report_code',
        'requested_by',
        'format',
        'status',
        'filters',
        'currency',
        'source_status',
        'row_count',
        'generated_at',
    ];

    protected $casts = [
        'filters' => 'array',
        'requested_by' => 'integer',
        'row_count' => 'integer',
        'generated_at' => 'datetime',
    ];

    /** @param  Builder<self>  $query */
    public function scopeForOrganization(Builder $query, string $organizationId): Builder
    {
        return $query->where('organization_id', $organizationId);
    }
}
