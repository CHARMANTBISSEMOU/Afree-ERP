<?php

declare(strict_types=1);

namespace Afree\Base\Documents;

/** Printable A4 documents with private, embedded organization branding. */
final class MonochromePdf
{
    private const LEFT = 44;
    private const RIGHT = 551;
    private const BOTTOM = 52;

    /**
     * The first line is the title. Table widths are relative weights. Page framing,
     * table headings and logo repeat on continuation pages.
     *
     * @param list<string> $lines
     * @param array{headers:list<string>,rows:list<list<string>>,widths?:list<int|float>}|null $table
     * @param list<string> $footer
     */
    public function render(array $lines, ?string $logoBytes = null, ?string $logoMime = null, ?array $table = null, array $footer = []): string
    {
        $logo = (new PdfLogo)->encode($logoBytes, $logoMime);
        $title = array_shift($lines) ?? '';
        $pages = [];
        $stream = '';
        $y = 0;

        $startPage = function () use (&$pages, &$stream, &$y, $title, $logo): void {
            if ($stream !== '') {
                $pages[] = $stream;
            }

            $stream = "0 g 0 G 0.75 w\n";
            $y = 790;
            if ($logo !== null) {
                $scale = min(110 / $logo['width'], 54 / $logo['height']);
                $w = $logo['width'] * $scale;
                $h = $logo['height'] * $scale;
                $stream .= sprintf("q %F 0 0 %F %F %F cm /Logo Do Q\n", $w, $h, self::RIGHT - $w, 794 - $h);
            }
            foreach ($this->wrap($title, $logo === null ? 495 : 376, 18) as $line) {
                $stream .= $this->text($line, self::LEFT, $y, 18, true);
                $y -= 22;
            }
            if ($logo !== null) {
                $y = min($y, 728);
            }
            $stream .= $this->rule($y + 4);
            $y -= 17;
        };
        $startPage();

        $paragraphs = function (array $paragraphs, bool $bold = false) use (&$stream, &$y, $startPage): void {
            foreach ($paragraphs as $line) {
                foreach ($this->wrap($line, self::RIGHT - self::LEFT, 10) as $part) {
                    if ($y < self::BOTTOM) {
                        $startPage();
                    }
                    $stream .= $this->text($part, self::LEFT, $y, 10, $bold);
                    $y -= 15;
                }
            }
        };
        $paragraphs($lines);

        if ($table !== null && $table['headers'] !== []) {
            $count = count($table['headers']);
            $weights = $table['widths'] ?? [];
            if (count($weights) !== $count || min($weights) <= 0) {
                $weights = array_fill(0, $count, 1);
            }
            $sum = array_sum($weights);
            $widths = array_map(static fn (int|float $weight): float => (self::RIGHT - self::LEFT) * $weight / $sum, $weights);

            $cells = fn (array $row): array => array_map(
                fn (int $i): array => $this->wrap($row[$i] ?? '', max(8.0, $widths[$i] - 11), 9),
                array_keys($widths),
            );
            $header = $cells($table['headers']);
            $headerHeight = count($header) === 0 ? 0 : max(array_map('count', $header)) * 11 + 10;
            $drawRow = function (array $pieces, int $lineCount, bool $bold) use (&$stream, &$y, $widths): void {
                $x = self::LEFT;
                foreach ($pieces as $i => $lines) {
                    foreach ($lines as $lineIndex => $line) {
                        $stream .= $this->text($line, $x + 5, $y - 11 - $lineIndex * 11, 9, $bold);
                    }
                    $x += $widths[$i];
                }
                $y -= $lineCount * 11 + 10;
                $stream .= $this->rule($y);
            };
            $heading = function () use (&$y, &$stream, $header, $headerHeight, $drawRow): void {
                $stream .= $this->rule($y);
                $drawRow($header, intdiv($headerHeight - 10, 11), true);
            };
            $y -= 8;
            if ($y - $headerHeight - 21 < self::BOTTOM) {
                $startPage();
            }
            $heading();

            foreach ($table['rows'] as $row) {
                $pieces = $cells($row);
                $lineCount = max(array_map('count', $pieces));
                if ($y - ($lineCount * 11 + 10) < self::BOTTOM) {
                    $startPage();
                    $heading();
                }
                // Extremely long cells can continue over multiple pages without clipping.
                for ($offset = 0; $offset < $lineCount; $offset += $fit) {
                    $fit = max(1, min($lineCount - $offset, intdiv($y - self::BOTTOM - 10, 11)));
                    $drawRow(array_map(static fn (array $parts): array => array_slice($parts, $offset, $fit), $pieces), $fit, false);
                    if ($offset + $fit < $lineCount) {
                        $startPage();
                        $heading();
                    }
                }
            }
        }

        if ($footer !== []) {
            if ($y - 12 - count($footer) * 15 < self::BOTTOM) {
                $startPage();
            }
            $y -= 18;
            $paragraphs($footer, true);
        }
        $pages[] = $stream;

        return $this->file($pages, $logo);
    }

    /** @return list<string> */
    private function wrap(string $text, float $width, int $size): array
    {
        $text = str_replace(["\r", "\n", "\t"], ' ', $text);
        $encoded = function_exists('iconv') ? iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text) : false;
        $text = $encoded === false ? preg_replace('/[^\x20-\x7E]/', '?', $text) ?? '' : $encoded;
        $text = preg_replace('/[\x00-\x1F\x7F]/', '', $text) ?? '';
        if ($text === '') {
            return [''];
        }

        $lines = [];
        $start = 0;
        $space = null;
        $used = 0.0;
        for ($i = 0, $len = strlen($text); $i < $len; $i++) {
            $char = $text[$i];
            $used += (str_contains(" .:;,!ijlI1'|", $char) ? .36
                : (str_contains('MW@mw%', $char) ? .91 : (ctype_upper($char) || ord($char) >= 128 ? .72 : .58))) * $size;
            if ($used > $width && $i > $start) {
                $break = $space !== null && $space > $start ? $space : $i;
                $lines[] = rtrim(substr($text, $start, $break - $start));
                $start = $text[$break] === ' ' ? $break + 1 : $break;
                $i = $start - 1;
                $space = null;
                $used = 0.0;
                continue;
            }
            if ($char === ' ') {
                $space = $i;
            }
        }
        if ($start < strlen($text)) {
            $lines[] = substr($text, $start);
        }

        return $lines;
    }

    private function text(string $line, float $x, int $y, int $size, bool $bold): string
    {
        $text = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $line);

        return sprintf("BT /%s %d Tf %F %d Td (%s) Tj ET\n", $bold ? 'F2' : 'F1', $size, $x, $y, $text);
    }

    private function rule(int $y): string
    {
        return self::LEFT.' '.$y.' m '.self::RIGHT.' '.$y." l S\n";
    }

    /** @param list<string> $pages @param array{width:int,height:int,filter:string,color:string,bytes:string}|null $logo */
    private function file(array $pages, ?array $logo): string
    {
        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '',
            3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
        ];
        $logoResource = '';
        if ($logo !== null) {
            $color = $logo['color'];
            $decode = '';
            if ($color === 'rgb' || $color === 'cmyk') {
                $cmyk = $color === 'cmyk';
                $colors = $cmyk ? '/C /M /Y /K' : '/R /G /B';
                $domain = $cmyk ? '0 1 0 1 0 1 0 1' : '0 1 0 1 0 1';
                $function = $cmyk
                    ? '{ exch 0.114 mul 3 -1 roll 0.587 mul add 3 -1 roll 0.299 mul add 1 exch sub exch 1 exch sub mul }'
                    : '{ 0.114 mul exch 0.587 mul add exch 0.299 mul add }';
                $functionId = count($objects) + 1;
                $objects[$functionId] = $this->stream('/FunctionType 4 /Domain ['.$domain.'] /Range [0 1]', $function);
                $color = '[/DeviceN ['.$colors.'] /DeviceGray '.$functionId.' 0 R]';
                if ($cmyk) {
                    $decode = ' /Decode [1 0 1 0 1 0 1 0]';
                }
            }
            $logoId = count($objects) + 1;
            $objects[$logoId] = $this->stream(
                '/Type /XObject /Subtype /Image /Width '.$logo['width'].' /Height '.$logo['height']
                .' /BitsPerComponent 8 /ColorSpace '.$color.' /Filter '.$logo['filter'].$decode,
                $logo['bytes'],
            );
            $logoResource = ' /XObject << /Logo '.$logoId.' 0 R >>';
        }

        $kids = [];
        foreach ($pages as $i => $body) {
            $pageId = count($objects) + 1;
            $kids[] = $pageId.' 0 R';
            $objects[$pageId] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842]'
                .' /Resources << /Font << /F1 3 0 R /F2 4 0 R >>'.$logoResource.' >> /Contents '.($pageId + 1).' 0 R >>';
            $objects[$pageId + 1] = $this->stream('', $body.$this->rule(40).$this->text('Page '.($i + 1).' / '.count($pages), 488, 26, 9, false));
        }
        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $kids).'] /Count '.count($pages).' >>';

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $xref = "0000000000 65535 f \n";
        foreach ($objects as $id => $object) {
            $xref .= sprintf("%010d 00000 n \n", strlen($pdf));
            $pdf .= $id." 0 obj\n".$object."\nendobj\n";
        }
        $start = strlen($pdf);
        $size = count($objects) + 1;

        return $pdf."xref\n0 $size\n".$xref."trailer\n<< /Size $size /Root 1 0 R >>\nstartxref\n$start\n%%EOF\n";
    }

    private function stream(string $attributes, string $bytes): string
    {
        return '<< '.$attributes.' /Length '.strlen($bytes)." >>\nstream\n".$bytes."\nendstream";
    }
}
