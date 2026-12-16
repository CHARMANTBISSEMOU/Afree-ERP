<?php

declare(strict_types=1);

namespace Afree\Partners\Tests\Feature\Import;

use Afree\Partners\Domain\Import\PartnerImport;
use Afree\Partners\Domain\Partner\Partner;
use Afree\Partners\Tests\Support\PartnersTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Tâche D3 : API d'import CSV (aperçu, import, confirmation, fichier d'erreurs, droits, isolation des organisations).
 *
 * Concepts POO / PHP utilisés :
 * - Héritage de Tests\TestCase et traits (RefreshDatabase, PartnersTestHelpers) : application Laravel démarrée, base vide, aides de préparation.
 * - UploadedFile::fake() : fabrique un faux fichier téléversé à partir d'un texte.
 * - Test de bout en bout : la requête traverse routes, middlewares, droits, contrôleur, base de données et stockage privé.
 */
final class ImportApiTest extends TestCase
{
    use PartnersTestHelpers;
    use RefreshDatabase;

    private const HEADER = "name;kind;is_customer;is_supplier;tax_id;email;phone\n";

    private const ALL = ['partners.import.run', 'partners.customer.create', 'partners.supplier.create'];

    private string $org;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->app->setLocale('fr');
        $this->org = $this->organization();
        foreach ([...$this->allPartnerPermissions(), 'partners.import.run'] as $code) {
            $this->declarePermission($code);
        }
    }

    /** @param array<string, mixed> $options */
    private function upload(string $rows, array $options = [], string $header = self::HEADER)
    {
        $file = UploadedFile::fake()->createWithContent('clients.csv', $header.$rows);

        return $this->post('/api/v1/partners/import', ['file' => $file] + $options, ['Accept' => 'application/json']);
    }

    private function importer(array $permissions = self::ALL): void
    {
        $this->actAs($this->memberWith($this->org, $permissions), $this->org);
    }

    public function test_supplier_directory_previews_and_confirms_only_suppliers(): void
    {
        $this->importer([...self::ALL, 'partners.supplier.read']);
        $this->get(route('partners.suppliers.index'))->assertOk()->assertSee('Importer des fournisseurs CSV');
        $this->get(route('partners.suppliers.import'))->assertOk()
            ->assertSee('Importer des fournisseurs')->assertSee(route('partners.api.import.suppliers.store'));
        $this->get(route('partners.suppliers.import.template'))->assertDownload('modele-import-fournisseurs.csv');

        $file = UploadedFile::fake()->createWithContent('fournisseurs.csv', self::HEADER
            ."Grossiste Démo;company;0;1;;;\n"
            ."Client voisin;company;1;0;;;\n"
            ."Partenaire mixte;company;1;1;;;\n");
        $response = $this->post('/api/v1/partners/import/fournisseurs', ['file' => $file], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('data.dry_run', true)->assertJsonPath('data.created_rows', 1)
            ->assertJsonPath('data.failed_rows', 2);
        $this->assertDatabaseCount('partners_partners', 0);

        $url = '/api/v1/partners/import/fournisseurs/'.$response->json('data.id').'/confirm';
        $this->postJson($url)->assertOk()->assertJsonPath('data.created_rows', 1)->assertJsonPath('data.failed_rows', 2);
        $this->postJson($url)->assertConflict();
        $this->assertDatabaseCount('partners_partners', 1);
        $this->assertDatabaseHas('partners_partners', ['name' => 'Grossiste Démo', 'is_supplier' => true, 'is_customer' => false]);
    }

    public function test_supplier_csv_requires_the_supplier_creation_permission(): void
    {
        $this->importer(['partners.import.run', 'partners.customer.create', 'partners.supplier.read']);
        $this->get(route('partners.suppliers.index'))->assertOk()->assertDontSee('Importer des fournisseurs CSV');
        $this->get(route('partners.suppliers.import'))->assertForbidden();
        $this->postJson('/api/v1/partners/import/fournisseurs')->assertForbidden();
    }

    public function test_upload_creates_partners_and_returns_the_report(): void
    {
        $this->importer();

        $response = $this->upload("Alpha Services;company;oui;non;M001;;\nBoulangerie Du Port;company;non;oui;;;\n");

        $response->assertCreated()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.dry_run', false)
            ->assertJsonPath('data.total_rows', 2)
            ->assertJsonPath('data.created_rows', 2)
            ->assertJsonPath('data.rows.0.status', 'created')
            ->assertJsonPath('data.errors_url', null);
        $this->assertSame(2, Partner::query()->forOrganization($this->org)->count());
        $import = PartnerImport::query()->forOrganization($this->org)->firstOrFail();
        $this->assertSame('clients.csv', $import->file_name);
        Storage::disk('local')->assertExists('partner-imports/'.$this->org.'/'.$import->id.'.csv');
    }

    public function test_dry_run_shows_the_preview_then_confirm_imports_it_once(): void
    {
        $this->importer();

        $preview = $this->upload("Alpha Services;company;oui;non;;;\nBoulangerie Du Port;company;oui;non;;;\n", ['dry_run' => 1]);

        $preview->assertOk()->assertJsonPath('data.status', 'previewed')->assertJsonPath('data.dry_run', true)->assertJsonPath('data.created_rows', 2);
        $this->assertSame(0, Partner::query()->count());
        $id = $preview->json('data.id');

        $this->postJson('/api/v1/partners/import/'.$id.'/confirm')
            ->assertOk()->assertJsonPath('data.status', 'completed')->assertJsonPath('data.dry_run', false)->assertJsonPath('data.created_rows', 2);
        $this->assertSame(2, Partner::query()->forOrganization($this->org)->count());

        $this->postJson('/api/v1/partners/import/'.$id.'/confirm')->assertStatus(409)->assertJsonPath('status', 409);
        $this->assertSame(2, Partner::query()->forOrganization($this->org)->count());
    }

    public function test_confirm_after_the_file_was_purged_answers_410(): void
    {
        $this->importer();
        $id = $this->upload("Alpha Services;company;oui;non;;;\n", ['dry_run' => 1])->json('data.id');
        Storage::disk('local')->delete('partner-imports/'.$this->org.'/'.$id.'.csv');

        $this->postJson('/api/v1/partners/import/'.$id.'/confirm')->assertStatus(410)->assertHeader('Content-Type', 'application/problem+json');
        $this->assertSame(0, Partner::query()->count());
    }

    public function test_failed_and_skipped_rows_go_to_the_report_and_to_the_error_file(): void
    {
        $this->importer();
        Partner::factory()->forOrganization($this->org)->create(['name' => 'Ancien Nom', 'email' => 'meme@mail.test']);

        $response = $this->upload("Alpha Services;company;oui;non;;;\n;company;oui;non;;;\nZeta Holding;company;oui;non;;meme@mail.test;\n");

        $response->assertCreated()->assertJsonPath('data.created_rows', 1)->assertJsonPath('data.failed_rows', 1)->assertJsonPath('data.skipped_rows', 1)
            ->assertJsonPath('data.rows.1.status', 'failed')->assertJsonPath('data.rows.1.errors.0.code', 'required')
            ->assertJsonPath('data.rows.2.status', 'skipped')->assertJsonPath('data.rows.2.errors.0.code', 'possible_duplicate');
        $url = $response->json('data.errors_url');
        $this->assertNotNull($url);

        $csv = $this->get($url)->assertOk()->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('Refusée', $csv);
        $this->assertStringContainsString('Nom : obligatoire', $csv);
        $this->assertStringContainsString('Mise de côté', $csv);
        $this->assertStringContainsString('doublon possible', $csv);
    }

    public function test_error_file_neutralizes_spreadsheet_formulas(): void
    {
        $this->importer();

        $url = $this->upload("=CMD();company;non;non;;;\n")->json('data.errors_url');

        $this->assertStringContainsString("'=CMD()", $this->get($url)->streamedContent());
    }

    public function test_error_file_is_reserved_to_its_author_and_to_their_organization(): void
    {
        $this->importer();
        $url = $this->upload(";company;oui;non;;;\n")->json('data.errors_url');

        $this->importer();
        $this->get($url)->assertForbidden();

        $other = $this->organization();
        $this->actAs($this->memberWith($other, self::ALL), $other);
        $this->get($url)->assertNotFound();
    }

    public function test_confirm_is_reserved_to_the_author(): void
    {
        $this->importer();
        $id = $this->upload("Alpha Services;company;oui;non;;;\n", ['dry_run' => 1])->json('data.id');

        $this->importer();
        $this->postJson('/api/v1/partners/import/'.$id.'/confirm')->assertForbidden();
        $this->assertSame(0, Partner::query()->count());
    }

    public function test_user_without_import_permission_gets_403(): void
    {
        $this->importer(['partners.customer.create']);

        $this->upload("Alpha Services;company;oui;non;;;\n")->assertForbidden()->assertHeader('Content-Type', 'application/problem+json');
        $this->assertSame(0, PartnerImport::query()->count());
    }

    public function test_anonymous_user_gets_401(): void
    {
        $this->post('/api/v1/partners/import')->assertUnauthorized()->assertJsonPath('status', 401);
    }

    public function test_rows_for_a_role_the_user_cannot_create_are_refused(): void
    {
        $this->importer(['partners.import.run', 'partners.customer.create']);

        $response = $this->upload("Alpha Services;company;oui;non;;;\nBoulangerie Du Port;company;non;oui;;;\n");

        $response->assertCreated()->assertJsonPath('data.created_rows', 1)->assertJsonPath('data.rows.1.errors.0.code', 'forbidden');
        $this->assertSame(1, Partner::query()->forOrganization($this->org)->count());
    }

    public function test_file_refused_as_a_whole_answers_422_and_leaves_no_trace(): void
    {
        $this->importer();

        $this->upload("Alpha;oui;non\n", [], "name;is_customer\n")->assertUnprocessable()->assertJsonPath('status', 422)->assertJsonStructure(['errors' => ['file']]);

        $this->assertSame(0, PartnerImport::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_preview_accepts_more_than_1000_rows_without_creating_partners(): void
    {
        $this->importer();
        $rows = '';
        for ($index = 1; $index <= 1001; $index++) {
            $rows .= "Client $index;company;oui;non;REF-$index;;\n";
        }

        $this->upload($rows, ['dry_run' => 1])->assertOk()
            ->assertJsonPath('data.status', 'previewed')
            ->assertJsonPath('data.total_rows', 1001);

        $this->assertSame(0, Partner::query()->count());
    }

    public function test_missing_file_answers_422(): void
    {
        $this->importer();

        $this->post('/api/v1/partners/import', [], ['Accept' => 'application/json'])->assertUnprocessable();
    }

    public function test_one_organization_never_sees_the_import_of_another(): void
    {
        $this->importer();
        $id = $this->upload("Alpha Services;company;oui;non;;;\n", ['dry_run' => 1])->json('data.id');

        $other = $this->organization();
        $this->actAs($this->memberWith($other, self::ALL), $other);
        $this->postJson('/api/v1/partners/import/'.$id.'/confirm')->assertNotFound();
        $this->postJson('/api/v1/partners/import/pas-un-uuid/confirm')->assertNotFound();
    }
}
