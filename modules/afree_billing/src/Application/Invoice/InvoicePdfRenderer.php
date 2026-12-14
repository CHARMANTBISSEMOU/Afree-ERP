<?php

declare(strict_types=1);

namespace Afree\Billing\Application\Invoice;

/** Small dependency-free text PDF renderer for printable invoice snapshots. */
final class InvoicePdfRenderer
{
    /** @param list<string> $lines */
    public function render(array $lines): string
    {
        $wrapped = [];
        foreach ($lines as $line) {
            $encoded = $this->toWinAnsi($line);
            foreach (explode("\n", wordwrap($encoded, 92, "\n", true)) as $part) {
                $wrapped[] = $part;
            }
        }

        $pages = array_chunk($wrapped, 52);
        if ($pages === []) {
            $pages = [['']];
        }

        $fontObjectId = 3 + (count($pages) * 2);
        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids ['.implode(' ', array_map(static fn (int $index): string => (3 + ($index * 2)).' 0 R', array_keys($pages))).'] /Count '.count($pages).' >>',
        ];

        foreach ($pages as $index => $pageLines) {
            $pageId = 3 + ($index * 2);
            $contentId = $pageId + 1;
            $stream = "BT\n/F1 10 Tf\n48 790 Td\n13 TL\n";
            foreach ($pageLines as $line) {
                $stream .= '('.$this->escape($line).") Tj\nT*\n";
            }
            $stream .= "ET\n";
            $objects[$pageId] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 '.$fontObjectId.' 0 R >> >> /Contents '.$contentId.' 0 R >>';
            $objects[$contentId] = '<< /Length '.strlen($stream).">>\nstream\n".$stream."endstream";
        }

        $objects[$fontObjectId] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        ksort($objects);

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [0];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= $id." 0 obj\n".$body."\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
        for ($id = 1; $id <= count($objects); $id++) {
            $pdf .= sprintf('%010d 00000 n ', $offsets[$id])."\n";
        }
        $pdf .= "trailer\n<< /Size ".(count($objects) + 1).' /Root 1 0 R >>' . "\nstartxref\n".$xrefOffset."\n%%EOF\n";

        return $pdf;
    }

    private function toWinAnsi(string $text): string
    {
        $encoded = function_exists('iconv') ? iconv('UTF-8', 'Windows-1252//TRANSLIT', $text) : false;

        return $encoded === false ? preg_replace('/[^\x20-\x7E]/', '?', $text) ?? '' : $encoded;
    }

    private function escape(string $text): string
    {
        return str_replace(["\\", '(', ')', "\r"], ["\\\\", '\\(', '\\)', ''], $text);
    }
}
