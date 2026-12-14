<?php

declare(strict_types=1);

namespace Afree\Partners\Tests\Integration\Export;

use Afree\Partners\Application\Export\PartnerExporter;
use Afree\Partners\Application\Import\CsvReader;
use Afree\Partners\Application\Import\ImportRowValidator;
use Afree\Partners\Application\Listing\PartnerListing;
use Afree\Partners\Domain\Partner\Partner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Tests\TestCase;

/** Tâche D4 : export CSV de la liste filtrée (base SQLite de test).
 *
 * Concepts POO / PHP utilisés :
 * - Héritage de Tests\TestCase et trait RefreshDatabase : application Laravel démarrée, base vide à chaque test.
 * - Flux php://temp : on écrit le CSV dans la mémoire puis on le relit, sans fichier sur le disque.
 * - Test de parité : la même liste de filtres passe par l'annuaire (PartnerListing) et par l'export, et les résultats doivent être identiques.
 */
final class PartnerExporterTest extends TestCase
{
    use RefreshDatabase;

    private string $org;

    private PartnerExporter $exporter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = (string) Str::uuid();
        $this->exporter = $this->app->make(PartnerExporter::class);
    }

    /** @param array<string, mixed> $filters @return array{string, int} le contenu du fichier et le nombre de fiches écrites */
    private function export(array $filters = [], string $role = 'customer'): array
    {
        $stream = fopen('php://temp', 'r+b');
        $count = $this->exporter->write($stream, $this->org, $role, $filters);
        rewind($stream);
        $content = (string) stream_get_contents($stream);
        fclose($stream);

        return [$content, $count];
    }

    /** @return list<list<?string>> les lignes du CSV (en-tête comprise), sans le BOM */
    private function parse(string $content): array
    {
        $stream = fopen('php://temp', 'r+b');
        fwrite($stream, substr($content, 3));
        rewind($stream);
        $rows = [];
        while (($cells = fgetcsv($stream, null, ';', '"', '')) !== false) {
            $rows[] = $cells;
        }
        fclose($stream);

        return $rows;
    }

    private function partner(array $attributes = []): Partner
    {
        return Partner::factory()->forOrganization($this->org)->create($attributes + ['tax_id' => null]);
    }

    public function test_file_starts_with_bom_and_header_then_one_line_per_partner(): void
    {
        $this->partner(['name' => 'Alpha Services']);
        $this->partner(['name' => 'Boulangerie Du Port']);

        [$content, $count] = $this->export();

        $this->assertSame(2, $count);
        $this->assertStringStartsWith("\xEF\xBB\xBF".implode(';', PartnerExporter::COLUMNS)."\n", $content);
        $this->assertCount(3, $this->parse($content)); // en-tête + 2 fiches
    }

    public function test_values_are_written_in_import_friendly_form(): void
    {
        $partner = $this->partner(['name' => 'Alpha Services', 'email' => 'a@alpha.test', 'phone' => '+237 600 00 00 01', 'tax_id' => 'M001']);
        $partner->forceFill(['is_supplier' => true])->save();

        $cells = $this->parse($this->export()[0])[1];

        $this->assertSame(
            [$partner->reference, 'Alpha Services', 'company', 'oui', 'oui', '', 'M001', 'a@alpha.test', '+237 600 00 00 01', '', '', 'active', now()->format('Y-m-d')],
            $cells,
        );
    }

    public function test_spreadsheet_formulas_are_neutralized_but_international_phones_stay_readable(): void
    {
        $this->partner(['name' => '=1+1', 'email' => '@cmd', 'notes' => '-note', 'phone' => '+237 600 00 00 01']);
        $this->partner(['name' => 'Beta', 'phone' => '+1+1']);

        $byName = [];
        foreach (array_slice($this->parse($this->export()[0]), 1) as $cells) {
            $byName[$cells[1]] = $cells;
        }

        $this->assertSame("'@cmd", $byName["'=1+1"][7]);
        $this->assertSame("'-note", $byName["'=1+1"][10]);
        $this->assertSame('+237 600 00 00 01', $byName["'=1+1"][8]);
        $this->assertSame("'+1+1", $byName['Beta'][8]);
    }

    public function test_only_the_requested_role_and_organization_are_exported(): void
    {
        $this->partner(['name' => 'Client Seul']);
        Partner::factory()->supplier()->forOrganization($this->org)->create(['name' => 'Fournisseur Seul', 'tax_id' => null]);
        Partner::factory()->create(['name' => 'Autre Organisation', 'tax_id' => null]);

        [$customers] = $this->export();
        [$suppliers] = $this->export([], 'supplier');

        $this->assertStringContainsString('Client Seul', $customers);
        $this->assertStringNotContainsString('Fournisseur Seul', $customers);
        $this->assertStringNotContainsString('Autre Organisation', $customers);
        $this->assertStringContainsString('Fournisseur Seul', $suppliers);
        $this->assertStringNotContainsString('Client Seul', $suppliers);
    }

    public function test_archived_partners_are_only_exported_when_asked(): void
    {
        $this->partner(['name' => 'Actif']);
        Partner::factory()->forOrganization($this->org)->archived()->create(['name' => 'Archivé', 'tax_id' => null]);

        $this->assertStringNotContainsString('Archivé', $this->export()[0]);
        $this->assertStringContainsString('Archivé', $this->export(['status' => 'all'])[0]);
        $this->assertStringNotContainsString('Actif', $this->export(['status' => 'archived'])[0]);
    }

    public function test_filters_give_the_same_partners_as_the_directory_listing(): void
    {
        $this->partner(['name' => 'Alpha Services', 'email' => 'a@alpha.test']);
        $this->partner(['name' => 'Boulangerie Du Port', 'trade_name' => 'Port & Co']);
        $this->partner(['name' => 'Mixte SARL', 'is_supplier' => true]);
        $this->partner(['name' => '100% Bio', 'email' => 'bio_test@mail.test']);
        Partner::factory()->forOrganization($this->org)->archived()->create(['name' => 'Zeta Holding', 'tax_id' => null]);
        Partner::factory()->supplier()->forOrganization($this->org)->create(['name' => 'Kappa Fournitures', 'tax_id' => null]);

        $sets = [
            [], ['status' => 'all'], ['state' => 'all'], ['status' => 'archived'], ['q' => 'alpha'], ['q' => 'SARL'], ['q' => '%'], ['q' => '_'],
            ['q' => 'port & co'], ['q' => 'bio_test'], ['sort' => 'created_at', 'direction' => 'desc'], ['sort' => 'reference', 'direction' => 'desc'],
            ['sort' => 'status', 'status' => 'all'], ['sort' => 'inconnu', 'direction' => 'bizarre'], ['status' => 'all', 'q' => 'zeta'],
        ];
        $listing = $this->app->make(PartnerListing::class);
        foreach (['customer', 'supplier'] as $role) {
            foreach ($sets as $filters) {
                $expected = $listing->paginate($this->org, $role, $filters + ['per_page' => 100])->pluck('id')->all();
                $actual = $this->exporter->query($this->org, $role, $filters)->pluck('id')->all();

                $this->assertSame($expected, $actual, $role.' '.json_encode($filters));
            }
        }
    }

    public function test_exported_file_can_be_imported_again(): void
    {
        $this->partner(['name' => 'Alpha Services', 'email' => 'a@alpha.test', 'phone' => '+237 600 00 00 01', 'website' => 'https://alpha.test', 'notes' => 'Une note']);
        $this->partner(['name' => 'Boulangerie Du Port', 'email' => null, 'phone' => null, 'website' => null, 'notes' => null]);

        [$content] = $this->export();
        $document = (new CsvReader)->readString($content);

        $this->assertSame(2, $document->count());
        foreach ($document->rows as $row) {
            $this->assertTrue((new ImportRowValidator)->validate($row)->isValid(), $row->get('name'));
        }
    }

    public function test_unknown_role_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->exporter->query($this->org, 'partenaire');
    }

    public function test_row_limit_defaults_to_10000_and_can_be_configured(): void
    {
        $this->assertSame(10000, $this->exporter->maxRows());

        config(['partners.export.max_rows' => 2]);

        $this->assertSame(2, $this->exporter->maxRows());
    }
}
