<?php

declare(strict_types=1);

namespace Afree\Partners\Tests\Feature\Partner;

use Afree\Partners\Application\Partner\Actor;
use Afree\Partners\Application\Partner\CreatePartner;
use Afree\Partners\Application\Partner\PartnerInput;
use Afree\Partners\Domain\Partner\DuplicatePartner;
use Afree\Partners\Domain\Partner\Partner;
use Afree\Partners\Tests\Support\PartnersTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Tâche A3 : créer un client ou un fournisseur (201 / 422 / 409 / 401 / 403 / autre entreprise).
 *
 * Concepts POO / PHP utilisés :
 * - Héritage : la classe de test hérite de Tests\TestCase (application Laravel démarrée) puis de PHPUnit\Framework\TestCase.
 * - Traits RefreshDatabase et PartnersTestHelpers : base vide pour chaque test et méthodes d'aide partagées.
 * - setUp() : redéfinition appelée avant chaque test ; parent::setUp() doit être appelé en premier.
 * - Chaque méthode test_… est un scénario indépendant ; les assert…() comparent le résultat obtenu au résultat attendu.
 */
final class CreatePartnerTest extends TestCase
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

    /** @return array<string, mixed> */
    private function payload(array $overrides = []): array
    {
        return $overrides + ['kind' => 'company', 'name' => 'École Les Acacias', 'tax_id' => ' m0123456789x ', 'email' => 'Contact@Acacias.test'];
    }

    public function test_customer_is_created_with_reference_and_normalized_tax_id(): void
    {
        $user = $this->memberWith($this->org, ['partners.customer.create']);
        $year = now()->year;
        $response = $this->actAs($user, $this->org)->postJson('/espace/afree_partners/clients', $this->payload());

        $response->assertCreated()
            ->assertJsonPath('data.reference', "CLI-$year-0001")
            ->assertJsonPath('data.tax_id', 'M0123456789X')
            ->assertJsonPath('data.email', 'contact@acacias.test')
            ->assertJsonPath('data.is_customer', true)
            ->assertJsonPath('data.is_supplier', false)
            ->assertJsonPath('data.status', 'active');
        $partner = Partner::query()->sole();
        $this->assertSame($this->org, $partner->organization_id);
        $this->assertSame($user->id, $partner->created_by);
        $response->assertHeader('Location', route('partners.show', $partner->id));

        $this->postJson('/espace/afree_partners/clients', $this->payload(['tax_id' => null, 'name' => 'Librairie']))
            ->assertCreated()->assertJsonPath('data.reference', "CLI-$year-0002");
    }

    public function test_supplier_gets_frn_reference_and_mixed_partner_gets_cli(): void
    {
        $user = $this->memberWith($this->org, ['partners.customer.create', 'partners.supplier.create']);
        $year = now()->year;
        $this->actAs($user, $this->org)->postJson('/espace/afree_partners/fournisseurs', $this->payload(['tax_id' => null]))
            ->assertCreated()->assertJsonPath('data.reference', "FRN-$year-0001")->assertJsonPath('data.is_supplier', true);
        $this->postJson('/espace/afree_partners/fournisseurs', $this->payload(['tax_id' => null, 'is_customer' => true, 'is_supplier' => true]))
            ->assertCreated()->assertJsonPath('data.reference', "CLI-$year-0001");
    }

    public function test_numbering_is_separate_for_each_organization(): void
    {
        $other = $this->organization();
        $year = now()->year;
        $this->actAs($this->memberWith($this->org, ['partners.customer.create']), $this->org)
            ->postJson('/espace/afree_partners/clients', $this->payload())->assertJsonPath('data.reference', "CLI-$year-0001");
        $this->actAs($this->memberWith($other, ['partners.customer.create']), $other)
            ->postJson('/espace/afree_partners/clients', $this->payload())->assertCreated()->assertJsonPath('data.reference', "CLI-$year-0001");
    }

    public function test_invalid_data_returns_422(): void
    {
        $this->actAs($this->memberWith($this->org, ['partners.customer.create']), $this->org);
        $this->postJson('/espace/afree_partners/clients', ['kind' => 'robot', 'email' => 'pas-un-email', 'website' => 'ftp://x', 'phone' => 'abc'])
            ->assertUnprocessable()->assertJsonValidationErrors(['kind', 'name', 'email', 'website', 'phone']);
        $this->postJson('/espace/afree_partners/clients', $this->payload(['is_customer' => false, 'is_supplier' => false]))
            ->assertUnprocessable()->assertJsonValidationErrors(['roles'])
            ->assertJsonFragment(['Cochez au moins un rôle : client ou fournisseur.']);
        $this->postJson('/espace/afree_partners/clients', $this->payload(['name' => str_repeat('a', 191)]))
            ->assertUnprocessable()->assertJsonValidationErrors(['name']);
        $this->assertSame(0, Partner::query()->count());
        $this->assertSame(0, DB::table('partners_sequences')->count());
    }

    public function test_duplicate_tax_id_returns_409_and_keeps_numbering(): void
    {
        $this->actAs($this->memberWith($this->org, ['partners.customer.create']), $this->org);
        $this->postJson('/espace/afree_partners/clients', $this->payload())->assertCreated();
        // Même NIU, saisi autrement : la normalisation le reconnaît.
        $this->postJson('/espace/afree_partners/clients', $this->payload(['tax_id' => 'M0123456789X  ', 'name' => 'Autre']))
            ->assertStatus(409)
            ->assertJsonPath('code', 'partners.duplicate_tax_id')
            ->assertJsonPath('errors.tax_id.0', 'Un partenaire de votre entreprise utilise déjà cet identifiant fiscal.');
        $this->assertSame(1, Partner::query()->count());
        // La transaction annulée a aussi annulé l'incrément du compteur.
        $this->assertSame(1, (int) DB::table('partners_sequences')->value('last_number'));
    }

    public function test_concurrent_duplicate_is_caught_by_the_database_constraint(): void
    {
        // Simule un collègue qui enregistre le même NIU juste avant nous : aucune vérification préalable
        // ne peut le voir, seule la contrainte unique tranche.
        Partner::factory()->forOrganization($this->org)->create(['tax_id' => 'M0123456789X']);
        $user = $this->memberWith($this->org, []);
        $this->expectException(DuplicatePartner::class);
        $this->app->make(CreatePartner::class)->handle(
            PartnerInput::fromArray($this->payload(['is_customer' => true])),
            new Actor($this->org, $user->id, (string) Str::uuid7()),
        );
    }

    public function test_guest_gets_401_and_unauthorized_member_gets_403(): void
    {
        $this->postJson('/espace/afree_partners/clients', $this->payload())->assertUnauthorized();

        $reader = $this->memberWith($this->org, ['partners.customer.read']);
        $this->actAs($reader, $this->org)->postJson('/espace/afree_partners/clients', $this->payload())->assertForbidden();
        // Droit client seulement : une fiche mixte demande aussi le droit fournisseur.
        $customerOnly = $this->memberWith($this->org, ['partners.customer.create']);
        $this->actAs($customerOnly, $this->org)
            ->postJson('/espace/afree_partners/clients', $this->payload(['is_customer' => true, 'is_supplier' => true]))->assertForbidden();
        $this->assertSame(0, Partner::query()->count());
    }

    public function test_member_of_another_organization_and_inactive_module_are_refused(): void
    {
        $outsider = $this->memberWith($this->organization(), ['partners.customer.create']);
        $this->actAs($outsider, $this->org)->postJson('/espace/afree_partners/clients', $this->payload())->assertForbidden();

        $this->setPartnersState($this->org, 'installed');
        $this->actAs($this->memberWith($this->org, ['partners.customer.create']), $this->org)
            ->postJson('/espace/afree_partners/clients', $this->payload())->assertNotFound();
    }
}
