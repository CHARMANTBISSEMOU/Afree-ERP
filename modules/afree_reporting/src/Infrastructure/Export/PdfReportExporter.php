<?php

declare(strict_types=1);

namespace Afree\Reporting\Infrastructure\Export;

use Afree\Reporting\Domain\Report\ReportResult;

/**
 * Génère un document PDF (%PDF-1.4) autonome sans dépendance externe,
 * sur le même modèle technique que le socle (PreviewInvoice), enrichi avec
 * l'encodage WinAnsiEncoding pour les accents français et la pagination.
 */
final class PdfReportExporter
{
    public function export(ReportResult $result): string
    {
        $lines = $this->buildLines($result);
        $pages = array_chunk($lines, 34);
        if ($pages === []) {
            $pages = [['']];
        }

        $pageCount = count($pages);
        $fontObjectId = 3 + ($pageCount * 2);

        $objects = [];
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';

        $kidRefs = [];
        for ($i = 0; $i < $pageCount; $i++) {
            $pageObjectId = 3 + ($i * 2);
            $contentObjectId = $pageObjectId + 1;
            $kidRefs[] = $pageObjectId.' 0 R';

            $objects[$pageObjectId] = sprintf(
                '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 %d 0 R >> >> /Contents %d 0 R >>',
                $fontObjectId,
                $contentObjectId,
            );

            $stream = $this->buildPageStream($pages[$i], $i === 0);
            $objects[$contentObjectId] = '<< /Length '.strlen($stream)." >>\nstream\n".$stream.'endstream';
        }

        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $kidRefs).'] /Count '.$pageCount.' >>';
        $objects[$fontObjectId] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';

        ksort($objects);

        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= $id." 0 obj\n".$body."\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $totalObjects = count($objects) + 1;
        $pdf .= "xref\n0 {$totalObjects}\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf."trailer\n<< /Size {$totalObjects} /Root 1 0 R >>\nstartxref\n{$xrefOffset}\n%%EOF\n";
    }

    /** @return list<string> */
    private function buildLines(ReportResult $result): array
    {
        $lines = [
            'AFREE-ERP · '.__($result->code->labelKey()),
            __('reporting::reporting.export.period').' : '.$result->filter->periodLabel(),
            __('reporting::reporting.export.currency').' : '.$result->currency,
            __('reporting::reporting.export.source_status').' : '.__('reporting::reporting.states.'.$result->sourceStatus),
            __('reporting::reporting.export.last_updated').' : '.($result->lastUpdatedAt ?? __('reporting::reporting.states.unavailable')),
            str_repeat('-', 72),
        ];

        if ($result->isSourceUnavailable()) {
            $lines[] = __('reporting::reporting.states.unavailable');

            return $lines;
        }

        foreach ($result->summary as $key => $value) {
            $label = __('reporting::reporting.summary.'.$key);
            $formatted = str_contains($key, 'count')
                ? (string) ($value ?? 0)
                : $result->formatAmount($value);
            $lines[] = $label.' : '.$formatted;
        }

        $lines[] = str_repeat('-', 72);
        $lines[] = implode(' | ', $result->columns);
        $lines[] = str_repeat('-', 72);

        if ($result->rows === []) {
            $lines[] = __('reporting::reporting.states.active_empty');

            return $lines;
        }

        foreach ($result->rows as $row) {
            $cells = array_map(static fn (mixed $cell): string => (string) ($cell ?? ''), $row);
            $lines[] = implode(' | ', $cells);
        }

        return $lines;
    }

    /** @param list<string> $lines */
    private function buildPageStream(array $lines, bool $firstPage): string
    {
        $stream = 'BT /F1 '.($firstPage ? '14' : '10').' Tf 42 795 Td ';
        foreach ($lines as $index => $line) {
            if ($index > 0) {
                $stream .= ($firstPage && $index === 1 ? '/F1 10 Tf 0 -24 Td ' : '0 -18 Td ');
            }
            $encoded = $this->encodePdfText($line);
            $stream .= '('.$encoded.') Tj ';
        }
        $stream .= "ET\n";

        return $stream;
    }

    private function encodePdfText(string $text): string
    {
        $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text);
        $latin = $converted !== false ? $converted : $text;

        return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', ' ', ' '], $latin);
    }
}
