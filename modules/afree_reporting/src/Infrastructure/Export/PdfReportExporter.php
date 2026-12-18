<?php

declare(strict_types=1);

namespace Afree\Reporting\Infrastructure\Export;

use Afree\Base\Documents\MonochromePdf;
use Afree\Organisation\Contracts\Dto\OrganizationLogo;
use Afree\Reporting\Domain\Report\ReportResult;

/** Prints the authorized report with the branding of its own organization. */
final class PdfReportExporter
{
    public function export(ReportResult $result, ?OrganizationLogo $logo = null, ?string $organizationName = null): string
    {
        $lines = [__($result->code->labelKey())];
        if ($organizationName !== null && $organizationName !== '') {
            $lines[] = $organizationName;
        }
        $lines[] = __('reporting::reporting.export.period').' : '.$result->filter->periodLabel();
        $lines[] = __('reporting::reporting.export.currency').' : '.$result->currency;
        $lines[] = __('reporting::reporting.export.source_status').' : '.__('reporting::reporting.states.'.$result->sourceStatus);
        $lines[] = __('reporting::reporting.export.last_updated').' : '.($result->lastUpdatedAt ?? __('reporting::reporting.states.unavailable'));

        $pdf = new MonochromePdf;
        if ($result->isSourceUnavailable()) {
            $lines[] = __('reporting::reporting.states.unavailable');

            return $pdf->render($lines, $logo?->bytes, $logo?->mimeType);
        }

        $lines[] = '';
        foreach ($result->summary as $key => $value) {
            $label = __('reporting::reporting.summary.'.$key);
            $formatted = str_contains($key, 'count')
                ? (string) ($value ?? 0)
                : $result->formatAmount($value);
            $lines[] = $label.' : '.$formatted;
        }

        if ($result->rows === []) {
            $lines[] = __('reporting::reporting.states.active_empty');
        }

        $rows = array_map(static fn (array $row): array => array_map(
            static fn (mixed $cell): string => (string) ($cell ?? ''),
            $row,
        ), $result->rows);
        $widths = array_map(static fn (string $header): int => min(24, max(8, mb_strlen($header))), $result->columns);
        foreach ($rows as $row) {
            foreach ($widths as $i => $current) {
                $widths[$i] = max($current, min(24, mb_strlen($row[$i] ?? '')));
            }
        }

        return $pdf->render($lines, $logo?->bytes, $logo?->mimeType, [
            'headers' => $result->columns,
            'rows' => $rows,
            'widths' => $widths,
        ]);
    }
}
