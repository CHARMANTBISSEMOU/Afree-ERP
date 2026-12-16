<?php

declare(strict_types=1);

namespace Afree\Reporting\Application\Report;

use Afree\Organisation\Contracts\Services\OrganizationProfileQuery;
use Afree\Reporting\Domain\Report\ReportCode;
use Afree\Reporting\Domain\Report\ReportFilter;
use Afree\Reporting\Domain\Report\ReportResult;
use Afree\Reporting\Domain\Report\ReportRuleViolation;
use Afree\Reporting\Domain\Report\ReportRun;
use Afree\Reporting\Infrastructure\Export\CsvReportExporter;
use Afree\Reporting\Infrastructure\Export\PdfReportExporter;

/**
 * Cas d'usage : exporter un rapport en CSV ou PDF en appliquant exactement les mêmes
 * filtres et droits que l'affichage écran (aucun export public permanent).
 */
final class ExportReport
{
    public function __construct(
        private readonly RunReport $runner,
        private readonly CsvReportExporter $csvExporter,
        private readonly PdfReportExporter $pdfExporter,
    ) {}

    /** @return array{run: ReportRun, result: ReportResult, content: string, content_type: string, filename: string} */
    public function handle(
        string $organizationId,
        int $userId,
        ReportCode $code,
        ReportFilter $filter,
        string $format,
    ): array {
        $normalizedFormat = strtolower(trim($format));
        if (! in_array($normalizedFormat, ['csv', 'pdf'], true)) {
            throw new ReportRuleViolation('reporting.invalid_format', 'format', 422);
        }

        ['run' => $run, 'result' => $result] = $this->runner->handle(
            organizationId: $organizationId,
            userId: $userId,
            code: $code,
            filter: $filter,
            format: $normalizedFormat,
        );

        $filename = sprintf('rapport-%s-%s.%s', $code->value, $filter->dateTo, $normalizedFormat);

        if ($normalizedFormat === 'csv') {
            return [
                'run' => $run,
                'result' => $result,
                'content' => $this->csvExporter->export($result),
                'content_type' => 'text/csv; charset=UTF-8',
                'filename' => $filename,
            ];
        }

        $profiles = app()->bound(OrganizationProfileQuery::class) ? app(OrganizationProfileQuery::class) : null;
        $organization = $profiles?->findByOrganization($organizationId);
        $logo = $profiles?->logoFor($organizationId);

        return [
            'run' => $run,
            'result' => $result,
            'content' => $this->pdfExporter->export(
                $result,
                $logo,
                $organization?->organizationId === $organizationId ? $organization->legalName : null,
            ),
            'content_type' => 'application/pdf',
            'filename' => $filename,
        ];
    }
}
