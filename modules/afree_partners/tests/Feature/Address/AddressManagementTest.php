<?php

declare(strict_types=1);

namespace Afree\Partners\Tests\Feature\Address;

use Afree\Partners\Application\Address\AddressInput;
use Afree\Partners\Application\Address\CreateAddress;
use Afree\Partners\Application\Partner\Actor;
use Afree\Partners\Domain\Address\Address;
use Afree\Partners\Domain\Address\AddressType;
use Afree\Partners\Domain\Partner\Partner;
use Afree\Partners\Tests\Support\PartnersTestHelpers;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Tests fonctionnels de la gestion des adresses et du critère d'acceptation officiel (tâche B3, issue #89).
 */
final class AddressManagementTest extends TestCase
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

    /**
     * Critère d'acceptation officiel du cahier des charges §5.2 :
     * « Créer un client avec 2 contacts et 2 adresses (facturation et livraison). »
     */
    public function test_customer_with_two_contacts_and_two_addresses_acceptance_criterion(): void
    {
        $partner = $this->partner();
        $user = $this->memberWith($this->org, ['partners.customer.read', 'partners.customer.update']);
        $this->actAs($user, $this->org);

        // 2 contacts (dont 1 principal)
        $this->postJson('/api/v1/partners/'.$partner->id.'/contacts', [
            'full_name' => 'Aminata Ndiaye',
            'job_title' => 'Directrice',
            'email' => 'direction@acacias.test',
            'is_primary' => true,
        ])->assertCreated();
        $this->postJson('/api/v1/partners/'.$partner->id.'/contacts', [
            'full_name' => 'Paul Mbarga',
            'job_title' => 'Comptable',
            'email' => 'compta@acacias.test',
            'is_primary' => false,
        ])->assertCreated();

        // 2 adresses (1 facturation par défaut + 1 livraison par défaut)
        $this->postJson('/api/v1/partners/'.$partner->id.'/addresses', [
            'type' => 'billing',
            'line1' => '12 rue des Écoles',
            'city' => 'Douala',
            'country' => 'cm',
            'is_default' => true,
        ])->assertCreated()->assertJsonPath('data.country', 'CM');

        $this->postJson('/api/v1/partners/'.$partner->id.'/addresses', [
            'type' => 'shipping',
            'line1' => 'Annexe Akwa, BP 402',
            'city' => 'Douala',
            'country' => 'CM',
            'is_default' => true,
        ])->assertCreated();

        $this->getJson('/api/v1/partners/'.$partner->id.'/contacts')->assertOk()->assertJsonPath('meta.total', 2);
        $this->getJson('/api/v1/partners/'.$partner->id.'/addresses')->assertOk()->assertJsonPath('meta.total', 2);

        $this->get('/espace/afree_partners/fiche/'.$partner->id)
            ->assertOk()
            ->assertSee('Aminata Ndiaye')
            ->assertSee('Paul Mbarga')
            ->assertSee('12 rue des Écoles')
            ->assertSee('Annexe Akwa, BP 402')
            ->assertSee('Facturation')
            ->assertSee('Livraison');
    }

    public function test_web_and_api_crud_default_switching_and_country_validation(): void
    {
        $partner = $this->partner();
        $user = $this->memberWith($this->org, ['partners.customer.read', 'partners.customer.update']);
        $this->actAs($user, $this->org);

        // Création web d'une première adresse de facturation par défaut.
        $this->post('/espace/afree_partners/fiche/'.$partner->id.'/adresses', [
            'type' => 'billing',
            'line1' => '10 avenue de la Liberté',
            'city' => 'Douala',
            'country' => 'cm',
            'is_default' => '1',
        ])->assertRedirect(route('partners.show', $partner->id).'#adresses');

        $first = Address::query()->forOrganization($this->org)->forPartner($partner->id)->sole();
        $this->assertSame('CM', $first->country);
        $this->assertTrue($first->is_default);

        // Une seconde adresse de facturation par défaut retire le drapeau de la première.
        $secondResponse = $this->postJson('/api/v1/partners/'.$partner->id.'/addresses', [
            'type' => 'billing',
            'line1' => '45 boulevard du 20 Mai',
            'city' => 'Yaoundé',
            'country' => 'CM',
            'is_default' => true,
        ]);
        $secondResponse->assertCreated();
        $secondId = (string) $secondResponse->json('data.id');
        $secondResponse->assertHeader('Location', '/api/v1/partners/'.$partner->id.'/addresses/'.$secondId);

        $this->assertFalse($first->fresh()->is_default);

        // Code pays invalide (3 lettres) -> 422 problem+json.
        $this->postJson('/api/v1/partners/'.$partner->id.'/addresses', [
            'type' => 'shipping',
            'line1' => 'Entrepôt Nord',
            'city' => 'Douala',
            'country' => 'CMR',
        ])->assertUnprocessable()
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonValidationErrors('country');

        // Mise à jour + suppression logique.
        $this->patchJson('/api/v1/partners/'.$partner->id.'/addresses/'.$secondId, [
            'type' => 'shipping',
            'line1' => '45 boulevard du 20 Mai',
            'city' => 'Yaoundé',
            'country' => 'fr',
            'is_default' => true,
        ])->assertOk()->assertJsonPath('data.type', 'shipping')->assertJsonPath('data.country', 'FR');

        $this->deleteJson('/api/v1/partners/'.$partner->id.'/addresses/'.$secondId)->assertNoContent();
        $this->assertSoftDeleted('partners_addresses', ['id' => $secondId]);
    }

    public function test_create_many_is_reusable_and_atomic(): void
    {
        $partner = $this->partner();
        $user = $this->memberWith($this->org, $this->allPartnerPermissions());
        $actor = new Actor($this->org, $user->id, 'corr-1');

        $created = app(CreateAddress::class)->createMany($partner, [
            new AddressInput(AddressType::Billing, '1 rue A', 'Douala', 'CM', isDefault: true),
            new AddressInput(AddressType::Shipping, '2 rue B', 'Yaoundé', 'CM', isDefault: true),
        ], $actor);

        $this->assertCount(2, $created);
        $this->assertSame('1 rue A', $created[0]->toSummary()->line1);
        $this->assertSame('CM', $created[0]->toSummary()->country);
    }

    public function test_permissions_auth_other_organization_and_archived_partner(): void
    {
        $partner = $this->partner();
        $foreignPartner = Partner::factory()->create();

        $this->getJson('/api/v1/partners/'.$partner->id.'/addresses')->assertUnauthorized();
        $this->post('/espace/afree_partners/fiche/'.$partner->id.'/adresses', [])->assertRedirect('/connexion');

        $reader = $this->memberWith($this->org, ['partners.customer.read']);
        $this->actAs($reader, $this->org);
        $this->getJson('/api/v1/partners/'.$partner->id.'/addresses')->assertOk();
        $this->postJson('/api/v1/partners/'.$partner->id.'/addresses', [
            'type' => 'billing', 'line1' => 'X', 'city' => 'Douala', 'country' => 'CM',
        ])->assertForbidden();

        $editor = $this->memberWith($this->org, $this->allPartnerPermissions());
        $this->actAs($editor, $this->org);
        $this->getJson('/api/v1/partners/'.$foreignPartner->id.'/addresses')->assertNotFound();

        $archived = $this->partner(['status' => 'archived', 'archived_at' => now()]);
        $this->postJson('/api/v1/partners/'.$archived->id.'/addresses', [
            'type' => 'billing', 'line1' => 'X', 'city' => 'Douala', 'country' => 'CM',
        ])->assertStatus(409)->assertJsonPath('code', 'partners.archived');
    }

    public function test_database_partial_unique_index_forbids_two_defaults_of_same_type(): void
    {
        $partner = $this->partner();
        Address::factory()->forPartner($partner)->billing()->asDefault()->create();

        $this->expectException(QueryException::class);

        DB::table('partners_addresses')->insert([
            'id' => (string) Str::uuid(),
            'organization_id' => $this->org,
            'partner_id' => $partner->id,
            'type' => 'billing',
            'line1' => 'Doublon défaut',
            'city' => 'Douala',
            'country' => 'CM',
            'is_default' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
