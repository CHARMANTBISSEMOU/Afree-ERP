<?php

declare(strict_types=1);

namespace Afree\Partners\Tests\Integration\Import;

use Afree\Partners\Application\Import\CsvDocument;
use Afree\Partners\Application\Import\CsvReader;
use Afree\Partners\Application\Import\ImportReport;
use Afree\Partners\Application\Import\ImportRowOutcome;
use Afree\Partners\Application\Import\PartnerImporter;
use Afree\Partners\Application\Partner\Actor;
use Afree\Partners\Contracts\Events\CustomerCreated;
use Afree\Partners\Domain\Partner\Partner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Tâche D3 : import de lignes CSV vers de vraies fiches (base SQLite de test).
 *
 * Concepts POO / PHP utilisés :
 * - Héritage : hérite de Tests\TestCase (application Laravel démarrée) ; RefreshDatabase repart d'une base vide à chaque test.
 * - Méthodes d'aide privées (doc, import) : construisent un CsvDocument à partir de texte et lancent l'import avec des valeurs par défaut.
 * - Event::fake : remplace l'envoi réel des événements pour vérifier lesquels sont partis.
 */
final class PartnerImporterTest extends TestCase
{
    use RefreshDatabase;

    private const HEADER = "name;kind;is_customer;is_supplier;tax_id;email;phone\n";

    private string $org;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = (string) Str::uuid();
    }

    private function doc(string $rows): CsvDocument
    {
        return (new CsvReader)->readString(self::HEADER.$rows);
    }

    /** @param list<string> $roles */
    private function import(string $rows, array $roles = ['customer', 'supplier'], bool $dryRun = false, bool $allowDuplicates = false): ImportReport
    {
        $actor = new Actor($this->org, 1, (string) Str::uuid());

        return $this->app->make(PartnerImporter::class)->import($actor, $this->doc($rows), $roles, $dryRun, $allowDuplicates);
    }

    public function test_valid_rows_are_created_with_references(): void
    {
        $report = $this->import("Alpha Services;company;oui;non;M001;alpha@a.test;\nBoulangerie Du Port;company;non;oui;;;\n");

        $this->assertSame(2, $report->created());
        $this->assertSame(0, $report->failed());
        $this->assertStringStartsWith('CLI-', $report->rows[0]->reference);
        $this->assertStringStartsWith('FRN-', $report->rows[1]->reference);
        $this->assertSame(2, Partner::query()->forOrganization($this->org)->count());
        $this->assertSame('M001', Partner::query()->forOrganization($this->org)->where('name', 'Alpha Services')->value('tax_id'));
    }

    public function test_row_with_both_roles_creates_one_record_with_both_roles(): void
    {
        $this->import("Alpha Services;company;oui;oui;;;\n");

        $partner = Partner::query()->forOrganization($this->org)->firstOrFail();
        $this->assertTrue($partner->is_customer);
        $this->assertTrue($partner->is_supplier);
    }

    public function test_invalid_row_is_reported_and_does_not_stop_the_others(): void
    {
        $report = $this->import("Alpha Services;company;oui;non;;;\n;company;oui;non;;;\nBoulangerie Du Port;company;oui;non;;;\n");

        $this->assertSame([ImportRowOutcome::CREATED, ImportRowOutcome::FAILED, ImportRowOutcome::CREATED], array_map(static fn (ImportRowOutcome $r): string => $r->status, $report->rows));
        $this->assertSame(3, $report->rows[1]->line);
        $this->assertSame('name', $report->rows[1]->errors[0]->field);
        $this->assertSame(2, Partner::query()->forOrganization($this->org)->count());
    }

    public function test_dry_run_saves_nothing_but_reports_what_would_happen(): void
    {
        Event::fake([CustomerCreated::class]);

        $report = $this->import("Alpha Services;company;oui;non;;;\nBoulangerie Du Port;company;oui;non;;;\n", dryRun: true);

        $this->assertTrue($report->dryRun);
        $this->assertSame(2, $report->created());
        $this->assertNull($report->rows[0]->reference);
        $this->assertSame(0, Partner::query()->count());
        Event::assertNotDispatched(CustomerCreated::class);
    }

    public function test_dry_run_still_detects_problems(): void
    {
        $report = $this->import("Alpha Services;company;oui;non;M001;;\nZeta Holding;company;oui;non;M001;;\n", dryRun: true);

        $this->assertSame(1, $report->created());
        $this->assertSame(1, $report->failed());
        $this->assertSame('duplicate_tax_id', $report->rows[1]->errors[0]->code);
    }

    public function test_tax_id_already_used_in_the_organization_is_refused(): void
    {
        Partner::factory()->forOrganization($this->org)->create(['name' => 'Ancien', 'tax_id' => 'M001']);

        $report = $this->import("Alpha Services;company;oui;non;m001;;\n");

        $this->assertSame(ImportRowOutcome::FAILED, $report->rows[0]->status);
        $this->assertSame('duplicate_tax_id', $report->rows[0]->errors[0]->code);
    }

    public function test_same_tax_id_in_another_organization_is_fine(): void
    {
        Partner::factory()->create(['name' => 'Ailleurs', 'tax_id' => 'M001']);

        $report = $this->import("Alpha Services;company;oui;non;M001;;\n");

        $this->assertSame(1, $report->created());
    }

    public function test_tax_id_repeated_inside_the_file_is_refused_on_its_second_line(): void
    {
        $report = $this->import("Alpha Services;company;oui;non;M001;;\nZeta Holding;company;oui;non;M001;;\n");

        $this->assertSame(ImportRowOutcome::CREATED, $report->rows[0]->status);
        $this->assertSame(ImportRowOutcome::FAILED, $report->rows[1]->status);
        $this->assertSame(1, Partner::query()->forOrganization($this->org)->count());
    }

    public function test_possible_duplicate_is_set_aside_with_the_existing_reference(): void
    {
        $existing = Partner::factory()->forOrganization($this->org)->create(['name' => 'Ancien Nom', 'email' => 'meme@mail.test']);

        $report = $this->import("Alpha Services;company;oui;non;;meme@mail.test;\n");

        $this->assertSame(ImportRowOutcome::SKIPPED, $report->rows[0]->status);
        $this->assertSame('possible_duplicate', $report->rows[0]->errors[0]->code);
        $this->assertSame($existing->reference, $report->rows[0]->errors[0]->context);
        $this->assertSame(1, $report->skipped());
        $this->assertSame(1, Partner::query()->forOrganization($this->org)->count());
    }

    public function test_possible_duplicates_can_be_allowed(): void
    {
        Partner::factory()->forOrganization($this->org)->create(['name' => 'Ancien Nom', 'email' => 'meme@mail.test']);

        $report = $this->import("Alpha Services;company;oui;non;;meme@mail.test;\n", allowDuplicates: true);

        $this->assertSame(1, $report->created());
        $this->assertSame(2, Partner::query()->forOrganization($this->org)->count());
    }

    public function test_two_alike_rows_in_the_same_file_second_is_set_aside(): void
    {
        $report = $this->import("Alpha Services;company;oui;non;;meme@mail.test;\nZeta Holding;company;oui;non;;meme@mail.test;\n");

        $this->assertSame([ImportRowOutcome::CREATED, ImportRowOutcome::SKIPPED], array_map(static fn (ImportRowOutcome $r): string => $r->status, $report->rows));
    }

    public function test_role_the_user_cannot_create_is_refused(): void
    {
        $report = $this->import("Alpha Services;company;oui;non;;;\nBoulangerie Du Port;company;non;oui;;;\n", ['customer']);

        $this->assertSame(ImportRowOutcome::CREATED, $report->rows[0]->status);
        $this->assertSame(ImportRowOutcome::FAILED, $report->rows[1]->status);
        $this->assertSame('forbidden', $report->rows[1]->errors[0]->code);
        $this->assertSame('supplier', $report->rows[1]->errors[0]->context);
        $this->assertSame(1, Partner::query()->forOrganization($this->org)->count());
    }

    public function test_created_partners_are_active_and_attributed_to_the_actor(): void
    {
        $this->import("Alpha Services;company;oui;non;;;\n");

        $partner = Partner::query()->forOrganization($this->org)->firstOrFail();
        $this->assertSame('active', $partner->status->value);
        $this->assertSame(1, $partner->created_by);
    }
}
