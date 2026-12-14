<?php

declare(strict_types=1);

namespace Afree\Partners\Tests\Feature\Contact;

use Afree\Partners\Domain\Contact\Contact;
use Afree\Partners\Domain\Partner\Partner;
use Afree\Partners\Tests\Support\PartnersTestHelpers;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Tests fonctionnels de la gestion des contacts (tâche B2, issue #88).
 *
 * Concepts POO / PHP utilisés :
 * - Tests Feature HTTP (web + API) : vérifie les codes 200, 201, 204, 401, 403, 404, 409, 422.
 * - Isolation multi-organisation et vérification de la contrainte SQL unique partielle.
 */
final class ContactManagementTest extends TestCase
{
    use PartnersTestHelpers;
    use RefreshDatabase;

    private string $org;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->setLocale('fr');
        $this->org = $this->organization();
        foreach ($this->allPartnerPermissions() as $code) {
            $this->declarePermission($code);
        }
    }

    private function partner(array $attributes = []): Partner
    {
        return Partner::factory()->forOrganization($this->org)->create($attributes + ['name' => 'École Les Acacias']);
    }

    public function test_web_tab_displays_creates_updates_and_soft_deletes_contacts(): void
    {
        $partner = $this->partner();
        $user = $this->memberWith($this->org, ['partners.customer.read', 'partners.customer.update']);
        $this->actAs($user, $this->org);

        $this->get('/espace/afree_partners/fiche/'.$partner->id)
            ->assertOk()
            ->assertSee('Aucun contact enregistré pour ce partenaire.')
            ->assertSee('Ajouter un contact');

        $this->post('/espace/afree_partners/fiche/'.$partner->id.'/contacts', [
            'full_name' => 'Aminata Ndiaye',
            'job_title' => 'Directrice',
            'email' => 'Aminata@Acacias.test',
            'phone' => '+237 6 99 00 00 01',
            'is_primary' => '1',
        ])->assertRedirect(route('partners.show', $partner->id).'#contacts');

        $first = Contact::query()->forOrganization($this->org)->forPartner($partner->id)->sole();
        $this->assertSame('aminata@acacias.test', $first->email);
        $this->assertTrue($first->is_primary);
        $this->assertSame($user->id, $first->created_by);

        // Ajout d'un second contact marqué principal : le premier perd automatiquement son statut principal.
        $this->post('/espace/afree_partners/fiche/'.$partner->id.'/contacts', [
            'full_name' => 'Paul Mbarga',
            'job_title' => 'Comptable',
            'email' => 'compta@acacias.test',
            'is_primary' => '1',
        ])->assertRedirect(route('partners.show', $partner->id).'#contacts');

        $this->assertFalse($first->fresh()->is_primary);
        $second = Contact::query()->forPartner($partner->id)->where('full_name', 'Paul Mbarga')->sole();
        $this->assertTrue($second->is_primary);

        // Affichage dans la fiche en fr et en en.
        $this->get('/espace/afree_partners/fiche/'.$partner->id)
            ->assertOk()
            ->assertSee('Aminata Ndiaye')
            ->assertSee('Paul Mbarga')
            ->assertSee('Contact principal');

        $this->app->setLocale('en');
        $this->get('/espace/afree_partners/fiche/'.$partner->id)
            ->assertOk()
            ->assertSee('Primary contact')
            ->assertSee('Add a contact');

        // Mise à jour + suppression logique.
        $this->put('/espace/afree_partners/fiche/'.$partner->id.'/contacts/'.$first->id, [
            'full_name' => 'Aminata Ndiaye-Bello',
            'job_title' => 'Directrice générale',
            'is_primary' => '1',
        ])->assertRedirect(route('partners.show', $partner->id).'#contacts');

        $this->assertTrue($first->fresh()->is_primary);
        $this->assertFalse($second->fresh()->is_primary);

        $this->delete('/espace/afree_partners/fiche/'.$partner->id.'/contacts/'.$first->id)
            ->assertRedirect(route('partners.show', $partner->id).'#contacts');

        $this->assertSoftDeleted('partners_contacts', ['id' => $first->id]);
    }

    public function test_api_crud_returns_envelope_location_and_problem_details(): void
    {
        $partner = $this->partner();
        $user = $this->memberWith($this->org, ['partners.customer.read', 'partners.customer.update']);
        $this->actAs($user, $this->org);

        $created = $this->postJson('/api/v1/partners/'.$partner->id.'/contacts', [
            'full_name' => 'Clarisse Tchoua',
            'job_title' => 'Acheteuse',
            'email' => 'clarisse@acacias.test',
            'phone' => '+237 6 70 00 00 00',
            'is_primary' => true,
        ]);

        $created->assertCreated()
            ->assertJsonPath('data.full_name', 'Clarisse Tchoua')
            ->assertJsonPath('data.is_primary', true)
            ->assertJsonMissingPath('data.deleted_at');

        $contactId = (string) $created->json('data.id');
        $created->assertHeader('Location', '/api/v1/partners/'.$partner->id.'/contacts/'.$contactId);

        $this->getJson('/api/v1/partners/'.$partner->id.'/contacts')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $contactId);

        $this->patchJson('/api/v1/partners/'.$partner->id.'/contacts/'.$contactId, [
            'full_name' => 'Clarisse Tchoua-Kuate',
            'email' => 'clarisse.k@acacias.test',
            'is_primary' => false,
        ])->assertOk()->assertJsonPath('data.full_name', 'Clarisse Tchoua-Kuate');

        // Validation 422 en problem+json.
        $this->postJson('/api/v1/partners/'.$partner->id.'/contacts', [
            'full_name' => '',
            'email' => 'not-an-email',
        ])->assertUnprocessable()
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonStructure(['title', 'status', 'errors' => ['full_name', 'email']]);

        $this->deleteJson('/api/v1/partners/'.$partner->id.'/contacts/'.$contactId)->assertNoContent();
        $this->getJson('/api/v1/partners/'.$partner->id.'/contacts')->assertOk()->assertJsonPath('meta.total', 0);
    }

    public function test_permissions_authentication_other_organization_and_archived_partner(): void
    {
        $partner = $this->partner();
        $foreignPartner = Partner::factory()->create();

        // 401 non connecté sur API, redirection sur web.
        $this->getJson('/api/v1/partners/'.$partner->id.'/contacts')
            ->assertUnauthorized()
            ->assertHeader('Content-Type', 'application/problem+json');
        $this->post('/espace/afree_partners/fiche/'.$partner->id.'/contacts', ['full_name' => 'Test'])
            ->assertRedirect('/connexion');

        // 403 lecture seule ne peut pas créer.
        $reader = $this->memberWith($this->org, ['partners.customer.read']);
        $this->actAs($reader, $this->org);
        $this->getJson('/api/v1/partners/'.$partner->id.'/contacts')->assertOk();
        $this->postJson('/api/v1/partners/'.$partner->id.'/contacts', ['full_name' => 'Interdit'])->assertForbidden();
        $this->post('/espace/afree_partners/fiche/'.$partner->id.'/contacts', ['full_name' => 'Interdit'])->assertForbidden();

        // 404 autre organisation.
        $editor = $this->memberWith($this->org, $this->allPartnerPermissions());
        $this->actAs($editor, $this->org);
        $this->getJson('/api/v1/partners/'.$foreignPartner->id.'/contacts')->assertNotFound();
        $this->postJson('/api/v1/partners/'.$foreignPartner->id.'/contacts', ['full_name' => 'X'])->assertNotFound();

        // 409 partenaire archivé.
        $archived = $this->partner(['status' => 'archived', 'archived_at' => now()]);
        $this->postJson('/api/v1/partners/'.$archived->id.'/contacts', ['full_name' => 'Bloqué'])
            ->assertStatus(409)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('code', 'partners.archived');
    }

    public function test_database_partial_unique_index_forbids_two_active_primary_contacts(): void
    {
        $partner = $this->partner();
        Contact::factory()->forPartner($partner)->primary()->create();

        $this->expectException(QueryException::class);

        DB::table('partners_contacts')->insert([
            'id' => (string) Str::uuid(),
            'organization_id' => $this->org,
            'partner_id' => $partner->id,
            'full_name' => 'Doublon principal',
            'is_primary' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
