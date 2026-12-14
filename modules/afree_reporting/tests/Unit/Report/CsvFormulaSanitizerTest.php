<?php

declare(strict_types=1);

namespace Afree\Reporting\Tests\Unit\Report;

require_once dirname(__DIR__, 2).'/ReportingTestCase.php';

use Afree\Reporting\Domain\Report\CsvFormulaSanitizer;
use PHPUnit\Framework\TestCase;

final class CsvFormulaSanitizerTest extends TestCase
{
    public function test_it_neutralizes_dangerous_spreadsheet_formula_prefixes(): void
    {
        $this->assertSame("'=SUM(A1:A2)", CsvFormulaSanitizer::sanitize('=SUM(A1:A2)'));
        $this->assertSame("'+cmd|'/C calc'!A0", CsvFormulaSanitizer::sanitize("+cmd|'/C calc'!A0"));
        $this->assertSame("'-1+1", CsvFormulaSanitizer::sanitize('-1+1'));
        $this->assertSame("'@SUM(1,2)", CsvFormulaSanitizer::sanitize('@SUM(1,2)'));
        $this->assertSame("'\t=1", CsvFormulaSanitizer::sanitize("\t=1"));
        $this->assertSame("' =1+1", CsvFormulaSanitizer::sanitize(' =1+1'));
    }

    public function test_it_preserves_safe_values_and_numbers(): void
    {
        $this->assertSame('École Les Acacias', CsvFormulaSanitizer::sanitize('École Les Acacias'));
        $this->assertSame('EX-001', CsvFormulaSanitizer::sanitize('EX-001'));
        $this->assertSame('50000', CsvFormulaSanitizer::sanitize(50000));
        $this->assertSame('', CsvFormulaSanitizer::sanitize(null));
        $this->assertSame(['École', "'=1+1", '25000'], CsvFormulaSanitizer::sanitizeRow(['École', '=1+1', 25000]));
    }
}
