<?php

declare(strict_types=1);

namespace Afree\Partners\Tests\Unit\Import;

use Afree\Partners\Application\Import\CsvReader;
use Afree\Partners\Application\Import\CsvReadException;
use PHPUnit\Framework\TestCase;

/** Tâche D1 : lecteur CSV, testé sans base de données.
 *
 * Concepts POO / PHP utilisés :
 * - Héritage : la classe de test hérite de PHPUnit\Framework\TestCase (pas besoin de démarrer Laravel ici).
 * - Chaque méthode test_… est un scénario indépendant ; assertSame compare valeur ET type.
 * - expectException : le test réussit seulement si le code testé lève l'exception annoncée.
 */
final class CsvReaderTest extends TestCase
{
    private const HEADER = 'name;kind;is_customer;is_supplier;tax_id;email';

    public function test_reads_semicolon_file(): void
    {
        $doc = (new CsvReader)->readString(self::HEADER."\nAcacias;company;oui;non;M01;a@b.cm\n");

        $this->assertSame(';', $doc->separator);
        $this->assertSame(1, $doc->count());
        $this->assertSame('Acacias', $doc->rows[0]->get('name'));
        $this->assertSame(2, $doc->rows[0]->line);
        $this->assertNull($doc->rows[0]->problem);
    }

    public function test_reads_comma_file(): void
    {
        $doc = (new CsvReader)->readString("name,is_customer,is_supplier\nAcacias,1,0\n");

        $this->assertSame(',', $doc->separator);
        $this->assertSame('1', $doc->rows[0]->get('is_customer'));
    }

    public function test_removes_utf8_bom_and_keeps_accents(): void
    {
        $doc = (new CsvReader)->readString("\xEF\xBB\xBF".self::HEADER."\nÉcole Les Acacias;company;oui;non;;\n");

        $this->assertSame('name', $doc->headers[0]);
        $this->assertSame('École Les Acacias', $doc->rows[0]->get('name'));
    }

    public function test_headers_are_case_and_space_insensitive(): void
    {
        $doc = (new CsvReader)->readString(" Name ;IS_CUSTOMER;Is_Supplier\nA;oui;non\n");

        $this->assertSame(['name', 'is_customer', 'is_supplier'], $doc->headers);
    }

    public function test_quoted_cells_may_contain_separator_and_newline(): void
    {
        $doc = (new CsvReader)->readString("name;is_customer;is_supplier;notes\nA;oui;non;\"ligne 1; suite\nligne 2\"\n");

        $this->assertSame("ligne 1; suite\nligne 2", $doc->rows[0]->get('notes'));
    }

    public function test_refuses_unclosed_last_cell_instead_of_swallowing_next_record(): void
    {
        try {
            (new CsvReader)->readString("name;is_customer;is_supplier;notes\r\nA;1;0;\"note\r\nB;0;1;valide\r\n");
            $this->fail('Le fichier incorpore une cellule sans guillemet fermant.');
        } catch (CsvReadException $error) {
            $this->assertSame('partners.import.invalid_quoting', $error->errorCode);
            $this->assertStringContainsString('Ligne 2', $error->getMessage());
        }
    }

    public function test_preserves_multiline_cells_double_quotes_and_physical_row_numbers(): void
    {
        $doc = (new CsvReader)->readString("name;is_customer;is_supplier;notes\r\nA;1;0;\"Dit \"\"oui\"\"\r\nà la suite\"\r\n\r\nB;0;1\r\n");
        $this->assertSame("Dit \"oui\"\r\nà la suite", $doc->rows[0]->get('notes'));
        $this->assertSame(2, $doc->rows[0]->line);
        $this->assertSame(5, $doc->rows[1]->line);
        $this->assertSame('partners.import.column_count', $doc->rows[1]->problem);
    }

    public function test_reports_physical_line_of_encoding_error_inside_quoted_cell(): void
    {
        $this->expectExceptionMessage('Ligne 3 : le fichier doit être encodé en UTF-8.');
        (new CsvReader)->readString("name;is_customer;is_supplier;notes\nA;1;0;\"valide\n\xE9\"\n");
    }

    public function test_blank_lines_are_skipped_and_line_numbers_kept(): void
    {
        $doc = (new CsvReader)->readString("name;is_customer;is_supplier\nA;oui;non\n\nB;non;oui\n");

        $this->assertSame(2, $doc->count());
        $this->assertSame(4, $doc->rows[1]->line);
    }

    public function test_unknown_columns_are_ignored(): void
    {
        $doc = (new CsvReader)->readString("name;is_customer;is_supplier;couleur\nA;oui;non;bleu\n");

        $this->assertArrayNotHasKey('couleur', $doc->rows[0]->values);
    }

    public function test_row_with_wrong_column_count_is_flagged_not_fatal(): void
    {
        $doc = (new CsvReader)->readString("name;is_customer;is_supplier\nA;oui\nB;non;oui\n");

        $this->assertSame('partners.import.column_count', $doc->rows[0]->problem);
        $this->assertNull($doc->rows[1]->problem);
    }

    public function test_missing_required_column_is_refused(): void
    {
        try {
            (new CsvReader)->readString("name;email\nA;a@b.cm\n");
            $this->fail('Une exception était attendue.');
        } catch (CsvReadException $e) {
            $this->assertSame('partners.import.missing_columns', $e->errorCode);
        }
    }

    public function test_duplicate_column_is_refused(): void
    {
        $this->expectException(CsvReadException::class);
        (new CsvReader)->readString("name;name;is_customer;is_supplier\nA;B;oui;non\n");
    }

    public function test_empty_file_and_header_only_file_are_refused(): void
    {
        foreach (['', "\n", "name;is_customer;is_supplier\n"] as $content) {
            try {
                (new CsvReader)->readString($content);
                $this->fail('Une exception était attendue.');
            } catch (CsvReadException $e) {
                $this->assertSame('partners.import.empty_file', $e->errorCode);
            }
        }
    }

    public function test_more_than_1000_rows_are_read_without_truncation(): void
    {
        $content = "name;is_customer;is_supplier\n".str_repeat("A;oui;non\n", 1000)."Dernière ligne;non;oui\n";

        $doc = (new CsvReader)->readString($content);

        $this->assertSame(1001, $doc->count());
        $this->assertSame('Dernière ligne', $doc->rows[1000]->get('name'));
        $this->assertNull($doc->rows[1000]->problem);
    }

    public function test_a_csv_file_over_two_mebibytes_is_read_without_truncation(): void
    {
        $row = str_repeat('A', 8192).";oui;non\n";
        $rowCount = intdiv(2 * 1024 * 1024, strlen($row)) + 1;
        $content = "name;is_customer;is_supplier\n".str_repeat($row, $rowCount)."Dernière ligne;non;oui\n";
        $this->assertGreaterThan(2 * 1024 * 1024, strlen($content));

        $path = tempnam(sys_get_temp_dir(), 'partners-csv');
        $this->assertNotFalse($path);
        try {
            $this->assertSame(strlen($content), file_put_contents($path, $content));
            $doc = (new CsvReader)->readFile($path, 'clients.csv');

            $this->assertSame($rowCount + 1, $doc->count());
            $this->assertSame('Dernière ligne', $doc->rows[$rowCount]->get('name'));
            $this->assertNull($doc->rows[$rowCount]->problem);
        } finally {
            unlink($path);
        }
    }

    public function test_non_utf8_content_is_refused(): void
    {
        try {
            (new CsvReader)->readString("name;is_customer;is_supplier\n\xC9cole;oui;non\n");
            $this->fail('Une exception était attendue.');
        } catch (CsvReadException $e) {
            $this->assertSame('partners.import.invalid_encoding', $e->errorCode);
        }
    }

    public function test_file_must_have_csv_extension(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'imp');
        file_put_contents($path, "name;is_customer;is_supplier\nA;oui;non\n");

        try {
            (new CsvReader)->readFile($path, 'clients.xlsx');
            $this->fail('Une exception était attendue.');
        } catch (CsvReadException $e) {
            $this->assertSame('partners.import.not_csv', $e->errorCode);
        } finally {
            unlink($path);
        }
    }

    public function test_reads_the_official_template(): void
    {
        $path = dirname(__DIR__, 3).'/resources/templates/partners_import_modele.csv';

        $doc = (new CsvReader)->readFile($path, 'partners_import_modele.csv');

        $this->assertSame(3, $doc->count());
        $this->assertSame('M012345678901A', $doc->rows[0]->get('tax_id'));
        $this->assertSame('', $doc->rows[1]->get('website'));
    }
}
