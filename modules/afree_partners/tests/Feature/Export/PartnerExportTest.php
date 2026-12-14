<?php

declare(strict_types=1);

namespace Afree\Partners\Tests\Feature\Export;

use Afree\Partners\Domain\Partner\Partner;
use Afree\Partners\Domain\Referential\PartnerCategory;
use Afree\Partners\Tests\Support\PartnersTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Tâche D4 : téléchargement CSV par la page web et par l'API, droits, filtres et limites.
 *
 * Concepts POO / PHP utilisés :
 * - Héritage de Tests\TestCase et traits (RefreshDatabase, PartnersTestHelpers) : application démarrée, base vide, aides de préparation.
 * - streamedContent() : lit le contenu d'une réponse envoyée en flux.
 * - Test de bout en bout : la requête traverse routes, middlewares, droits, filtres validés, base de données et écriture du fichier.
 */
final class PartnerExportTest extends TestCase
{
    use PartnersTestHelpers;
    use RefreshDatabase;

    private const WEB = '/espace/afree_partners';

    private const API = '/api/v1/partners';

    private string $org;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = $this->organization();
        foreach ($this->allPartnerPermissions() as $code) {
            $this->declarePermission($code);
        }
    }

    private function partner(array $attributes = []): Partner
    {
        return Partner::factory()->forOrganization($this->org)->create($attributes + ['tax_id' => null]);
    }

    private function reader(array $permissions = ['partners.customer.read', 'partners.supplier.read']): void
    {
        $this->actAs($this->memberWith($this->org, $permissions), $this->org);
    }

    public function test_web_export_downloads_the_filtered_list_of_the_organization(): void
    {
        $this->partner(['name' => 'Alpha Services']);
        $this->partner(['name' => 'Boulangerie Du Port']);
        Partner::factory()->create(['name' => 'Autre Organisation', 'tax_id' => null]);
        $this->reader();

        $response = $this->get(self::WEB.'/clients/export?q=alpha')->assertOk();

        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('clients-', (string) $response->headers->get('Content-Disposition'));
        $csv = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBFreference;name;", $csv);
        $this->assertStringContainsString('Alpha Services', $csv);
        $this->assertStringNotContainsString('Boulangerie Du Port', $csv);
        $this->assertStringNotContainsString('Autre Organisation', $csv);
    }

    public function test_status_filter_and_suppliers_route(): void
    {
        Partner::factory()->supplier()->forOrganization($this->org)->archived()->create(['name' => 'Ancien Fournisseur', 'tax_id' => null]);
        Partner::factory()->supplier()->forOrganization($this->org)->create(['name' => 'Fournisseur Actif', 'tax_id' => null]);
        $this->reader();

        $default = $this->get(self::WEB.'/fournisseurs/export')->assertOk()->streamedContent();
        $all = $this->get(self::WEB.'/fournisseurs/export?status=all')->assertOk()->streamedContent();

        $this->assertStringContainsString('Fournisseur Actif', $default);
        $this->assertStringNotContainsString('Ancien Fournisseur', $default);
        $this->assertStringContainsString('Ancien Fournisseur', $all);
    }

    public function test_both_directory_links_keep_filters_and_sort_without_pagination(): void
    {
        $category = PartnerCategory::factory()->forOrganization($this->org)->create();
        $this->partner(['name' => 'Alpha Client', 'category_id' => $category->id]);
        $this->partner(['name' => 'Zulu Client', 'category_id' => $category->id]);
        Partner::factory()->supplier()->forOrganization($this->org)->create([
            'name' => 'Supplier One', 'category_id' => $category->id, 'tax_id' => null,
        ]);
        $this->reader();

        foreach ([['clients', 'customers', 'Client'], ['fournisseurs', 'suppliers', 'Supplier']] as [$path, $routeName, $term]) {
            $query = [
                'q' => $term,
                'state' => 'all',
                'category_id' => $category->id,
                'sort' => 'reference',
                'direction' => 'desc',
                'per_page' => 30,
                'page' => 2,
            ];
            $response = $this->get(self::WEB.'/'.$path.'?'.http_build_query($query))->assertOk();
            $exportUrl = route('partners.'.$routeName.'.export', [
                'q' => $term, 'state' => 'all', 'category_id' => $category->id,
                'sort' => 'reference', 'direction' => 'desc',
            ]);
            $response->assertSee('href="'.e($exportUrl).'"', false)
                ->assertSee('Exporter en CSV');
            $this->assertStringNotContainsString('per_page=', html_entity_decode($exportUrl));
            $this->assertStringNotContainsString('page=', html_entity_decode($exportUrl));
        }
    }

    public function test_client_and_supplier_downloads_apply_filters_and_sorting(): void
    {
        $category = PartnerCategory::factory()->forOrganization($this->org)->create();
        $otherCategory = PartnerCategory::factory()->forOrganization($this->org)->create();
        $this->partner(['name' => 'Alpha Client', 'category_id' => $category->id]);
        $this->partner(['name' => 'Zulu Client', 'category_id' => $category->id]);
        $this->partner(['name' => 'Other Client', 'category_id' => $otherCategory->id]);
        Partner::factory()->supplier()->forOrganization($this->org)->archived()->create([
            'name' => 'Alpha Supplier', 'category_id' => $category->id, 'tax_id' => null,
        ]);
        Partner::factory()->supplier()->forOrganization($this->org)->create([
            'name' => 'Zulu Supplier', 'category_id' => $category->id, 'tax_id' => null,
        ]);
        Partner::factory()->supplier()->forOrganization($this->org)->create([
            'name' => 'Other Supplier', 'category_id' => $otherCategory->id, 'tax_id' => null,
        ]);
        $this->reader();

        $cases = [
            [self::WEB, 'clients', 'Client', 'desc', 'Zulu Client', 'Alpha Client', 'Other Client'],
            [self::API, 'clients', 'Client', 'desc', 'Zulu Client', 'Alpha Client', 'Other Client'],
            [self::WEB, 'fournisseurs', 'Supplier', 'asc', 'Alpha Supplier', 'Zulu Supplier', 'Other Supplier'],
            [self::API, 'fournisseurs', 'Supplier', 'asc', 'Alpha Supplier', 'Zulu Supplier', 'Other Supplier'],
        ];

        foreach ($cases as [$base, $role, $term, $direction, $first, $second, $excluded]) {
            $csv = $this->get($base.'/'.$role.'/export?'.http_build_query([
                'q' => $term, 'status' => 'all', 'category_id' => $category->id,
                'sort' => 'name', 'direction' => $direction,
            ]))->assertOk()->streamedContent();

            $this->assertStringContainsString($first, $csv);
            $this->assertStringContainsString($second, $csv);
            $this->assertLessThan(strpos($csv, $second), strpos($csv, $first));
            $this->assertStringNotContainsString($excluded, $csv);
        }
    }

    public function test_export_requires_the_read_permission_of_the_exported_role(): void
    {
        $this->partner(['name' => 'Alpha Services']);
        $this->reader(['partners.customer.read']);

        $this->get(self::WEB.'/clients/export')->assertOk();
        $this->get(self::WEB.'/fournisseurs/export')->assertForbidden();
        $this->getJson(self::API.'/fournisseurs/export')->assertForbidden()->assertHeader('Content-Type', 'application/problem+json');
    }

    public function test_api_export_returns_the_csv_and_problem_details_for_errors(): void
    {
        $this->partner(['name' => 'Alpha Services']);
        $this->get(self::API.'/clients/export')->assertUnauthorized()->assertJsonPath('status', 401);

        $this->reader();

        $this->assertStringContainsString('Alpha Services', $this->get(self::API.'/clients/export')->assertOk()->streamedContent());
        $this->getJson(self::API.'/clients/export?state=nimporte')->assertUnprocessable()->assertJsonPath('status', 422);
        $this->getJson(self::API.'/clients/export?sort=notes')->assertUnprocessable();
    }

    public function test_formulas_are_neutralized_in_the_download(): void
    {
        $this->partner(['name' => '=1+1']);
        $this->reader();

        $this->assertStringContainsString("'=1+1", $this->get(self::WEB.'/clients/export')->streamedContent());
    }

    public function test_too_many_rows_ask_the_user_to_narrow_the_filters(): void
    {
        $this->partner(['name' => 'Alpha Services']);
        $this->partner(['name' => 'Boulangerie Du Port']);
        $this->partner(['name' => 'Zeta Holding']);
        $this->reader();
        config(['partners.export.max_rows' => 2]);

        $this->getJson(self::API.'/clients/export')->assertUnprocessable();
        $this->getJson(self::API.'/clients/export?q=alpha')->assertOk();
    }

    public function test_organization_without_the_module_gets_404(): void
    {
        $other = $this->organization(false);
        $this->actAs($this->memberWith($other, ['partners.customer.read']), $other);

        $this->get(self::WEB.'/clients/export')->assertNotFound();
    }
}
