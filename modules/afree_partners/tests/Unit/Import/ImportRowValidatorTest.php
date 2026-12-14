<?php

declare(strict_types=1);

namespace Afree\Partners\Tests\Unit\Import;

use Afree\Partners\Application\Import\CsvRow;
use Afree\Partners\Application\Import\ImportRowValidator;
use Afree\Partners\Application\Import\RowError;
use Afree\Partners\Domain\Partner\PartnerKind;
use PHPUnit\Framework\TestCase;

/** Tâche D3 : contrôle d'une ligne du fichier, sans base de données.
 *
 * Concepts POO / PHP utilisés :
 * - Méthode d'aide privée (row, codes) : évite de répéter la construction d'une ligne et l'extraction des codes d'erreur.
 * - array_map : transforme la liste d'erreurs en liste de textes « champ:code » faciles à comparer.
 */
final class ImportRowValidatorTest extends TestCase
{
    /** @param array<string, string> $values */
    private function row(array $values, ?string $problem = null): CsvRow
    {
        return new CsvRow(2, $values + ['name' => 'Acacias', 'is_customer' => 'oui', 'is_supplier' => 'non'], $problem);
    }

    /** @param list<RowError> $errors @return list<string> */
    private function codes(array $errors): array
    {
        return array_map(static fn (RowError $e): string => $e->field.':'.$e->code, $errors);
    }

    public function test_minimal_row_is_valid_and_defaults_to_company(): void
    {
        $result = (new ImportRowValidator)->validate($this->row([]));

        $this->assertTrue($result->isValid());
        $this->assertSame(PartnerKind::Company, $result->input->kind);
        $this->assertSame(['customer'], $result->input->roles());
    }

    public function test_full_row_is_converted_to_a_partner_input(): void
    {
        $result = (new ImportRowValidator)->validate($this->row([
            'name' => '  École Les Acacias ', 'kind' => 'Individual', 'is_customer' => 'OUI', 'is_supplier' => 'x',
            'trade_name' => 'Acacias', 'tax_id' => ' m012 ', 'email' => 'CONTACT@Acacias.test', 'phone' => '+237 600 00 00 01',
            'website' => 'https://acacias.test', 'notes' => 'Note',
        ]));

        $input = $result->input;
        $this->assertSame('École Les Acacias', $input->name);
        $this->assertSame(PartnerKind::Individual, $input->kind);
        $this->assertSame(['customer', 'supplier'], $input->roles());
        $this->assertSame('M012', $input->taxId);
        $this->assertSame('contact@acacias.test', $input->email);
        $this->assertSame('+237 600 00 00 01', $input->phone);
    }

    public function test_boolean_words_are_understood(): void
    {
        foreach (['oui', 'o', 'yes', 'true', 'vrai', '1', 'X'] as $yes) {
            $this->assertTrue((new ImportRowValidator)->validate($this->row(['is_customer' => $yes, 'is_supplier' => 'non']))->isValid(), $yes);
        }
        foreach (['non', 'n', 'no', 'false', 'faux', '0', ''] as $no) {
            $this->assertTrue((new ImportRowValidator)->validate($this->row(['is_customer' => 'oui', 'is_supplier' => $no]))->isValid(), $no);
        }
    }

    public function test_unknown_boolean_word_is_an_error(): void
    {
        $result = (new ImportRowValidator)->validate($this->row(['is_customer' => 'peut-être']));

        $this->assertSame(['is_customer:invalid_boolean'], $this->codes($result->errors));
    }

    public function test_at_least_one_role_is_required(): void
    {
        $result = (new ImportRowValidator)->validate($this->row(['is_customer' => 'non', 'is_supplier' => 'non']));

        $this->assertSame(['roles:required'], $this->codes($result->errors));
    }

    public function test_name_is_required_and_limited(): void
    {
        $validator = new ImportRowValidator;

        $this->assertSame(['name:required'], $this->codes($validator->validate($this->row(['name' => '  ']))->errors));
        $this->assertSame(['name:too_long'], $this->codes($validator->validate($this->row(['name' => str_repeat('a', 191)]))->errors));
        $this->assertTrue($validator->validate($this->row(['name' => str_repeat('a', 190)]))->isValid());
    }

    public function test_invalid_kind_email_phone_and_website(): void
    {
        $result = (new ImportRowValidator)->validate($this->row([
            'kind' => 'association', 'email' => 'pas-un-email', 'phone' => 'abc', 'website' => 'ftp://exemple.test',
        ]));

        $this->assertSame(['kind:invalid', 'email:invalid', 'phone:invalid', 'website:invalid'], $this->codes($result->errors));
    }

    public function test_all_errors_of_a_row_are_reported_together(): void
    {
        $result = (new ImportRowValidator)->validate($this->row(['name' => '', 'email' => 'x', 'is_customer' => 'non']));

        $this->assertSame(['name:required', 'roles:required', 'email:invalid'], $this->codes($result->errors));
    }

    public function test_length_limits(): void
    {
        $result = (new ImportRowValidator)->validate($this->row(['trade_name' => str_repeat('a', 191), 'tax_id' => str_repeat('1', 51), 'notes' => str_repeat('n', 5001)]));

        $this->assertSame(['trade_name:too_long', 'tax_id:too_long', 'notes:too_long'], $this->codes($result->errors));
    }

    public function test_row_with_wrong_column_count_is_refused(): void
    {
        $result = (new ImportRowValidator)->validate($this->row([], 'partners.import.column_count'));

        $this->assertSame(['row:column_count'], $this->codes($result->errors));
    }
}
