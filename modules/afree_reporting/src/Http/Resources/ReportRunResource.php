<?php

declare(strict_types=1);

namespace Afree\Reporting\Http\Resources;

use Afree\Reporting\Domain\Report\ReportResult;
use Afree\Reporting\Domain\Report\ReportRun;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Ressource JSON d'une exécution de rapport (POST /api/v1/reporting/reports/{code}/run).
 */
final class ReportRunResource extends JsonResource
{
    public function __construct(
        private readonly ReportRun $run,
        private readonly ReportResult $result,
    ) {
        parent::__construct($run);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'run_id' => $this->run->id,
            'report_code' => $this->run->report_code,
            'status' => $this->run->status,
            'format' => $this->run->format,
            'organization_id' => $this->run->organization_id,
            'filters' => $this->result->filter->toArray(),
            'currency' => $this->result->currency,
            'source_status' => $this->result->sourceStatus,
            'last_updated_at' => $this->result->lastUpdatedAt,
            'summary' => $this->result->summary,
            'columns' => $this->result->columns,
            'rows' => $this->result->rows,
            'row_count' => $this->result->rowCount(),
            'generated_at' => $this->run->generated_at?->toIso8601String(),
        ];
    }
}
