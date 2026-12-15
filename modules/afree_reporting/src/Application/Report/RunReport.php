<?php

declare(strict_types=1);

namespace Afree\Reporting\Application\Report;

use Afree\Reporting\Contracts\Events\ReportGenerated;
use Afree\Reporting\Domain\Report\ReportCode;
use Afree\Reporting\Domain\Report\ReportDefinition;
use Afree\Reporting\Domain\Report\ReportFilter;
use Afree\Reporting\Domain\Report\ReportResult;
use Afree\Reporting\Domain\Report\ReportRun;
use Illuminate\Support\Facades\DB;

/**
 * Cas d'usage : exécuter un rapport, enregistrer sa trace technique dans reporting_report_runs
 * et émettre l'événement ReportGenerated.
 */
final class RunReport
{
    public function __construct(private readonly ReportDataSource $source) {}

    /** @return array{run: ReportRun, result: ReportResult} */
    public function handle(
        string $organizationId,
        int $userId,
        ReportCode $code,
        ReportFilter $filter,
        string $format = 'screen',
    ): array {
        $result = $this->source->build($code, $organizationId, $filter);
        $now = now();

        $run = DB::transaction(function () use ($organizationId, $userId, $code, $filter, $format, $result, $now): ReportRun {
            $definition = ReportDefinition::query()
                ->forOrganization($organizationId)
                ->where('code', $code->value)
                ->first();

            $run = ReportRun::query()->create([
                'organization_id' => $organizationId,
                'definition_id' => $definition?->id,
                'report_code' => $code->value,
                'requested_by' => $userId,
                'format' => $format,
                'status' => $result->isSourceUnavailable() ? 'unavailable' : 'completed',
                'filters' => $filter->toArray(),
                'currency' => $result->currency,
                'source_status' => $result->sourceStatus,
                'row_count' => $result->rowCount(),
                'generated_at' => $now,
            ]);

            ReportGenerated::dispatch(
                runId: (string) $run->id,
                organizationId: $organizationId,
                reportCode: $code->value,
                format: $format,
                requestedBy: $userId,
                filters: $filter->toArray(),
                sourceStatus: $result->sourceStatus,
                rowCount: $result->rowCount(),
                generatedAt: $now->toIso8601String(),
            );

            return $run;
        });

        return ['run' => $run, 'result' => $result];
    }
}
