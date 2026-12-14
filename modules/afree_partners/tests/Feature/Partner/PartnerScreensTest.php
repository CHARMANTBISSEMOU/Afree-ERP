<?php

declare(strict_types=1);

namespace Afree\Partners\Tests\Feature\Partner;

use Afree\Partners\Contracts\Events\CustomerArchived;
use Afree\Partners\Contracts\Events\CustomerUpdated;
use Afree\Partners\Contracts\Events\SupplierCreated;
use Afree\Partners\Domain\Partner\Partner;
use Afree\Partners\Tests\Support\PartnersTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\View;
use Tests\TestCase;

/** Tâche A4 : fiche, modification, onglets des autres membres, textes fr/en, droits.
 *
 * Concepts POO / PHP utilisés :
 * - Héritage : la classe de test hérite de Tests\TestCase (application Laravel démarrée) puis de PHPUnit\Framework\TestCase.
 * - Traits RefreshDatabase et PartnersTestHelpers : base vide pour chaque test et méthodes d'aide partagées.
 * - setUp() : redéfinition appelée avant chaque test ; parent::setUp() doit être appelé en premier.
 * - Chaque méthode test_… est un scénario indépendant ; les assert…() comparent le résultat obtenu au résultat attendu.
 */
final class PartnerScreensTest extends TestCase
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
        return Partner::factory()->forOrganization($this->org)->create($attributes + ['name' => 'École Les Acacias', 'tax_id' => 'M01']);
    }

    public function test_record_page_shows_identity_roles_and_placeholders(): void
    {
        $partner = $this->partner(['email' => 'a@b.test', 'notes' => "Ligne 1\nLigne 2"]);
        $this->actAs($this->memberWith($this->org, ['partners.customer.read']), $this->org);
        $this->get('/espace/afree_partners/fiche/'.$partner->id)->assertOk()
            ->assertSee('<h1>École Les Acacias</h1>', false)
            ->assertSee($partner->reference)
            ->assertSee('data-role="customer"', false)
            ->assertSee('Identifiant fiscal (NIU)')
            ->assertSee('mailto:a@b.test', false)
            ->assertSee('Non renseigné')
            ->assertSee('Aucun contact enregistré pour ce partenaire.')
            ->assertSee('Aucune adresse enregistrée pour ce partenaire.')
            // Lecture seule : ni bouton Modifier ni bouton Archiver.
            ->assertDontSee(route('partners.edit', $partner->id), false)
            ->assertDontSee('/archiver', false);
        $this->getJson('/espace/afree_partners/fiche/'.$partner->id)->assertOk()->assertJsonPath('data.id', $partner->id);
    }

    public function test_texts_follow_the_locale(): void
    {
        $partner = $this->partner();
        $this->actAs($this->memberWith($this->org, ['partners.customer.read']), $this->org);
        $this->app->setLocale('en');
        $this->get('/espace/afree_partners/fiche/'.$partner->id)->assertOk()->assertSee('Tax identifier')->assertSee('Partner record');
    }

    public function test_tabs_of_other_members_are_displayed_when_their_views_exist(): void
    {
        $dir = sys_get_temp_dir().'/partners-ext-'.uniqid();
        mkdir($dir.'/fiche/tabs', 0777, true);
        mkdir($dir.'/fiche/alerts', 0777, true);
        file_put_contents($dir.'/fiche/tabs/contacts.blade.php', '<p data-testid="contacts">Contacts de {{ $partner->name }}</p>');
        file_put_contents($dir.'/fiche/tabs/addresses.blade.php', '<p data-testid="addresses">Adresses</p>');
        file_put_contents($dir.'/fiche/alerts/duplicates.blade.php', '<div data-testid="duplicates">Doublon possible</div>');
        View::prependNamespace('partners', $dir);

        $partner = $this->partner();
        $this->actAs($this->memberWith($this->org, ['partners.customer.read']), $this->org);
        $this->get('/espace/afree_partners/fiche/'.$partner->id)->assertOk()
            ->assertSee('Contacts de École Les Acacias')->assertSee('data-testid="addresses"', false)
            ->assertSee('data-testid="duplicates"', false)->assertDontSee('Cet onglet sera disponible prochainement.');
    }

    public function test_other_organization_unknown_id_and_missing_read_right(): void
    {
        $foreign = Partner::factory()->create();
        $this->actAs($this->memberWith($this->org, $this->allPartnerPermissions()), $this->org);
        $this->get('/espace/afree_partners/fiche/'.$foreign->id)->assertNotFound();
        $this->get('/espace/afree_partners/fiche/'.$foreign->id.'/modifier')->assertNotFound();
        $this->putJson('/espace/afree_partners/fiche/'.$foreign->id, ['kind' => 'company', 'name' => 'X', 'is_customer' => true])->assertNotFound();
        $this->post('/espace/afree_partners/fiche/'.$foreign->id.'/archiver')->assertNotFound();
        $this->get('/espace/afree_partners/fiche/pas-un-uuid')->assertNotFound();
        $this->assertSame('École Les Acacias', $this->partner()->name);
        $this->assertNotSame('X', $foreign->fresh()->name);

        $supplier = Partner::factory()->supplier()->forOrganization($this->org)->create();
        $this->actAs($this->memberWith($this->org, ['partners.customer.read']), $this->org);
        $this->get('/espace/afree_partners/fiche/'.$supplier->id)->assertForbidden();
    }

    public function test_edit_and_update_keep_the_reference(): void
    {
        $partner = $this->partner();
        $reference = $partner->reference;
        $user = $this->memberWith($this->org, ['partners.customer.read', 'partners.customer.update']);
        $this->actAs($user, $this->org);
        $this->get('/espace/afree_partners/fiche/'.$partner->id)->assertSee(route('partners.edit', $partner->id), false);
        $this->get('/espace/afree_partners/fiche/'.$partner->id.'/modifier')->assertOk()
            ->assertSee('Modifier École Les Acacias')->assertSee('value="PUT"', false)->assertSee('value="M01"', false);

        $this->put('/espace/afree_partners/fiche/'.$partner->id, [
            'kind' => 'company', 'name' => 'École Les Acacias SARL', 'is_customer' => '1', 'is_supplier' => '0', 'tax_id' => 'm01', 'phone' => '+237 6 99 00 00 00',
        ])->assertRedirect(route('partners.show', $partner->id))->assertSessionHas('module_status');
        $partner->refresh();
        $this->assertSame('École Les Acacias SARL', $partner->name);
        $this->assertSame($reference, $partner->reference);
        $this->assertSame($user->id, $partner->updated_by);
    }

    public function test_update_refuses_duplicates_missing_rights_and_archived_records(): void
    {
        $this->partner(['tax_id' => 'TAKEN']);
        $partner = $this->partner(['tax_id' => 'MINE']);
        $data = ['kind' => 'company', 'name' => 'Y', 'is_customer' => true, 'tax_id' => 'taken'];

        $this->actAs($this->memberWith($this->org, ['partners.customer.read']), $this->org)
            ->putJson('/espace/afree_partners/fiche/'.$partner->id, $data)->assertForbidden();
        $this->get('/espace/afree_partners/fiche/'.$partner->id.'/modifier')->assertForbidden();

        $this->actAs($this->memberWith($this->org, ['partners.customer.update']), $this->org);
        $this->putJson('/espace/afree_partners/fiche/'.$partner->id, $data)->assertStatus(409)->assertJsonPath('code', 'partners.duplicate_tax_id');
        // Ajouter le rôle fournisseur demande aussi le droit de modifier les fournisseurs.
        $this->putJson('/espace/afree_partners/fiche/'.$partner->id, ['tax_id' => 'MINE', 'is_supplier' => true] + $data)->assertForbidden();
        $this->putJson('/espace/afree_partners/fiche/'.$partner->id, ['is_customer' => false] + $data)->assertUnprocessable()->assertJsonValidationErrors('roles');
        $this->assertSame('MINE', $partner->fresh()->tax_id);

        $archived = $this->partner(['tax_id' => null, 'status' => 'archived', 'archived_at' => now()]);
        $this->putJson('/espace/afree_partners/fiche/'.$archived->id, ['tax_id' => null] + $data)->assertStatus(409)->assertJsonPath('code', 'partners.archived');
        $this->get('/espace/afree_partners/fiche/'.$archived->id.'/modifier')->assertRedirect(route('partners.show', $archived->id));
    }

    public function test_role_changes_emit_matching_events(): void
    {
        Event::fake([SupplierCreated::class, CustomerUpdated::class, CustomerArchived::class]);
        $partner = $this->partner(['tax_id' => null]);
        $this->actAs($this->memberWith($this->org, $this->allPartnerPermissions()), $this->org);
        $base = ['kind' => 'company', 'name' => 'École Les Acacias'];

        $this->putJson('/espace/afree_partners/fiche/'.$partner->id, $base + ['is_customer' => true, 'is_supplier' => true])->assertOk();
        Event::assertDispatched(SupplierCreated::class, fn (SupplierCreated $e) => $e->supplierId === $partner->id);
        Event::assertDispatched(CustomerUpdated::class);

        $this->putJson('/espace/afree_partners/fiche/'.$partner->id, $base + ['is_customer' => false, 'is_supplier' => true])->assertOk()
            ->assertJsonPath('data.reference', $partner->reference);
        Event::assertDispatched(CustomerArchived::class, fn (CustomerArchived $e) => $e->customerId === $partner->id);
    }

    public function test_saving_without_change_emits_nothing(): void
    {
        Event::fake([CustomerUpdated::class]);
        $partner = $this->partner(['tax_id' => null, 'email' => null]);
        $this->actAs($this->memberWith($this->org, $this->allPartnerPermissions()), $this->org)
            ->putJson('/espace/afree_partners/fiche/'.$partner->id, ['kind' => 'company', 'name' => 'École Les Acacias', 'is_customer' => true])->assertOk();
        Event::assertNotDispatched(CustomerUpdated::class);
    }

    /** @return array<string, mixed> */
    private function formPayload(array $overrides = []): array
    {
        return $overrides + ['kind' => 'company', 'name' => 'École Les Acacias', 'tax_id' => ' m0123456789x ', 'email' => 'Contact@Acacias.test'];
    }

    public function test_create_screens_need_login_and_create_right(): void
    {
        $this->get('/espace/afree_partners/nouveau-client')->assertRedirect('/connexion');
        $this->actAs($this->memberWith($this->org, ['partners.customer.read']), $this->org);
        $this->get('/espace/afree_partners/nouveau-client')->assertForbidden();
        $this->get('/espace/afree_partners/nouveau-fournisseur')->assertForbidden();
    }

    public function test_web_form_creates_and_redirects_to_the_record(): void
    {
        $this->actAs($this->memberWith($this->org, ['partners.customer.create', 'partners.supplier.create', 'partners.customer.read']), $this->org);
        $this->get('/espace/afree_partners/nouveau-client')->assertOk()
            ->assertSee('<h1>Ajouter un client</h1>', false)
            ->assertSee('type="hidden" name="is_customer" value="1"', false)
            ->assertSee('E-mail de facturation')->assertDontSee('E-mail pour les commandes');
        $this->get('/espace/afree_partners/nouveau-fournisseur')->assertOk()
            ->assertSee('type="hidden" name="is_supplier" value="1"', false)
            ->assertSee('E-mail pour les commandes')->assertDontSee('E-mail de facturation');

        $response = $this->post('/espace/afree_partners/clients', $this->formPayload(['is_customer' => '1', 'is_supplier' => '0']));
        $partner = Partner::query()->sole();
        $response->assertRedirect(route('partners.show', $partner->id))->assertSessionHas('module_status', 'Fiche '.$partner->reference.' créée.');

        // Les deux cases décochées : l'erreur « au moins un rôle » est bien affichée.
        $this->from('/espace/afree_partners/nouveau-client')
            ->post('/espace/afree_partners/clients', $this->formPayload(['tax_id' => null, 'is_customer' => '0', 'is_supplier' => '0']))
            ->assertRedirect('/espace/afree_partners/nouveau-client')->assertSessionHasErrors('roles');
        $this->from('/espace/afree_partners/nouveau-client')
            ->post('/espace/afree_partners/clients', $this->formPayload(['is_customer' => '1', 'is_supplier' => '0']))
            ->assertRedirect('/espace/afree_partners/nouveau-client')->assertSessionHasErrors('tax_id');
    }

    public function test_module_routes_take_priority_over_the_socle_preview(): void
    {
        $this->actAs($this->memberWith($this->org, ['partners.customer.create']), $this->org);
        $this->get('/espace/afree_partners/nouveau-client')->assertOk()->assertSee('action="'.route('partners.customers.store').'"', false);
        $this->get('/espace/afree_partners/clients')->assertForbidden();
        $this->actAs($this->memberWith($this->org, ['partners.customer.read']), $this->org);
        $this->partner();
        $this->get('/espace/afree_partners/clients')->assertOk()->assertSee('École Les Acacias')->assertDontSee('Données d’illustration');
    }
}
