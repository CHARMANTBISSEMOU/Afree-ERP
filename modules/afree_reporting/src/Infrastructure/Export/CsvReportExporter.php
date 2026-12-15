<?php

declare(strict_types=1);

namespace Afree\Reporting\Infrastructure\Export;

use Afree\Reporting\Domain\Report\CsvFormulaSanitizer;
use Afree\Reporting\Domain\Report\ReportResult;

/**
 * Génère un fichier CSV sécurisé (protection anti-formules tableur) reprenant
 * exactement les filtres, le périmètre et l'état de source affichés à l'écran.
 */
final class CsvReportExporter
{
    public function export(ReportResult $result): string
    {
        $handle = fopen('php://temp', 'r+b');
        if ($handle === false) {
            throw new \RuntimeException('Impossible d’ouvrir le flux mémoire CSV.');
        }

        // BOM UTF-8 pour une lecture correcte des accents français dans Excel.
        fwrite($handle, "\xEF\xBB\xBF");

        $this->writeSanitizedRow($handle, [
            __('reporting::reporting.export.report'),
            __($result->code->labelKey()),
        ]);
        $this->writeSanitizedRow($handle, [
            __('reporting::reporting.export.period'),
            $result->filter->periodLabel(),
        ]);
        $this->writeSanitizedRow($handle, [
            __('reporting::reporting.export.currency'),
            $result->currency,
        ]);
        $this->writeSanitizedRow($handle, [
            __('reporting::reporting.export.source_status'),
            __('reporting::reporting.states.'.$result->sourceStatus),
        ]);
        $this->writeSanitizedRow($handle, [
            __('reporting::reporting.export.last_updated'),
            $result->lastUpdatedAt ?? __('reporting::reporting.states.unavailable'),
        ]);

        fputcsv($handle, []);

        if ($result->isSourceUnavailable()) {
            $this->writeSanitizedRow($handle, [__('reporting::reporting.states.unavailable')]);
        } else {
            $this->writeSanitizedRow($handle, $result->columns);
            foreach ($result->rows as $row) {
                $this->writeSanitizedRow($handle, $row);
            }
        }

        rewind($handle);
        $content = stream_get_contents($handle);
        fclose($handle);

        return $content === false ? '' : $content;
    }

    /**
     * @param  resource  $handle
     * @param  list<mixed>  $row
     */
    private function writeSanitizedRow($handle, array $row): void
    {
        fputcsv($handle, CsvFormulaSanitizer::sanitizeRow($row));
    }
}
