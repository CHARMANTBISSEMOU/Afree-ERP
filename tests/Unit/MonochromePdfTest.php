<?php

declare(strict_types=1);

namespace Tests\Unit;

use Afree\Base\Documents\MonochromePdf;
use Afree\Base\Documents\PdfLogo;
use PHPUnit\Framework\TestCase;

final class MonochromePdfTest extends TestCase
{
    public function test_png_logo_is_converted_to_gray_and_transparency_prints_white_without_gd(): void
    {
        $png = $this->logo();
        $logo = (new PdfLogo)->encode($png, 'image/png');

        $this->assertNotNull($logo);
        $this->assertSame(2, $logo['width']);
        $this->assertSame(1, $logo['height']);
        $this->assertSame('/DeviceGray', $logo['color']);
        $this->assertSame(chr(76).chr(255), gzuncompress($logo['bytes']));
        $this->assertNull((new PdfLogo)->encode($png, 'image/jpeg'));
        $this->assertNull((new PdfLogo)->encode(substr($png, 0, 25), 'image/png'));
    }

    public function test_page_numbers_and_logo_repeat_and_table_does_not_truncate_long_cells(): void
    {
        $renderer = new MonochromePdf;
        $rows = array_fill(0, 45, ['BIC', '1 000', '50 000 XAF']);
        $rows[] = [str_repeat('article à rallonge ', 300).'fin de la description', '8', '500 XAF'];
        $pdf = $renderer->render(['Devis 12-001', 'Dorf Super'], $this->logo(), 'image/png', [
            'headers' => ['Article', 'Quantité', 'Total TTC'],
            'rows' => $rows,
            'widths' => [3, 1, 1],
        ], ['Somme libellée en XAF']);

        $this->assertStringStartsWith('%PDF-1.4', $pdf);
        $this->assertGreaterThan(2, substr_count($pdf, '/Logo Do'));
        $this->assertSame(substr_count($pdf, '/Logo Do'), substr_count($pdf, '(Article) Tj'));
        $this->assertSame(1, substr_count($pdf, '/Subtype /Image'));
        $this->assertStringContainsString('description', $pdf);
        $this->assertStringContainsString('Page 2 / ', $pdf);
        $this->assertStringEndsWith("%%EOF\n", $pdf);
    }

    private function logo(): string
    {
        return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAIAAAABCAYAAAD0In+KAAAAEUlEQVR4nGP4z8Dwn4HhPwMADvoC/uLqlUwAAAAASUVORK5CYII=', true);
    }
}
