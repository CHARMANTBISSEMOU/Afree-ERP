<?php

declare(strict_types=1);

namespace Afree\Reporting\Tests\Unit\Report;

require_once dirname(__DIR__, 2).'/ReportingTestCase.php';

use Afree\Reporting\Domain\Report\ReportCode;
use Afree\Reporting\Domain\Report\ReportFilter;
use Afree\Reporting\Domain\Report\ReportResult;
use Afree\Reporting\Infrastructure\Export\PdfReportExporter;
use Afree\Reporting\Tests\ReportingTestCase;

final class PdfReportExporterTest extends ReportingTestCase
{
    public function test_it_builds_valid_multipage_pdf_and_handles_unavailable_state(): void
    {
        $exporter = new PdfReportExporter;
        $filter = ReportFilter::fromArray([
            'date_from' => '2026-12-01',
            'date_to' => '2026-12-12',
            'timezone' => 'Africa/Douala',
        ]);

        $rows = [];
        for ($i = 1; $i <= 40; $i++) {
            $rows[] = ['2026-12-05', 'EX-'.$i, 'École Les Acacias', 50000, 20000, 30000, 'Partiellement payée'];
        }

        $result = new ReportResult(
            code: ReportCode::InvoicesPayments,
            organizationId: 'org-1',
            filter: $filter,
            currency: 'FCFA',
            sourceStatus: 'active',
            lastUpdatedAt: '2026-12-12 15:00:00',
            summary: ['invoiced_total' => 50000, 'paid_total' => 20000, 'remaining_total' => 30000],
            columns: ['Date', 'Facture', 'Client', 'Facturé', 'Encaissé', 'Reste à payer', 'Statut'],
            rows: $rows,
        );

        $pdf = $exporter->export($result);
        $this->assertStringStartsWith("%PDF-1.4\n", $pdf);
        $this->assertStringEndsWith("%%EOF\n", $pdf);
        $this->assertMatchesRegularExpression('~/Count (?:[2-9]|[1-9][0-9]+)\b~', $pdf);
        $this->assertStringContainsString('EX-1)', $pdf);
        $this->assertStringContainsString('EX-40)', $pdf);
        $this->assertGreaterThan(1, substr_count($pdf, '(Client) Tj'));
        $this->assertStringContainsString('/WinAnsiEncoding', $pdf);

        $unavailable = new ReportResult(
            code: ReportCode::Sales,
            organizationId: 'org-1',
            filter: $filter,
            currency: 'FCFA',
            sourceStatus: 'unavailable',
            lastUpdatedAt: null,
            summary: ['orders_count' => null, 'total_amount' => null],
            columns: ['Date', 'Référence'],
            rows: [],
        );

        $unavailablePdf = $exporter->export($unavailable);
        $this->assertStringStartsWith("%PDF-1.4\n", $unavailablePdf);
        $this->assertStringContainsString('indisponibles', $unavailablePdf);
    }
}
