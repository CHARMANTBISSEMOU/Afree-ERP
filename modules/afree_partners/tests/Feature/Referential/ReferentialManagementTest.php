<?php

declare(strict_types=1);

namespace Afree\Partners\Tests\Feature\Referential;

use Afree\Partners\Application\Referential\EnsureDefaultPaymentTerms;
use Afree\Partners\Domain\Referential\PartnerCategory;
use Afree\Partners\Domain\Referential\PaymentTerm;
use Afree\Partners\Tests\Support\PartnersTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Tests fonctionnels des catégories et conditions de paiement (tâche B4, issue #90).
 */
final class ReferentialManagementTest extends TestCase
{
    use PartnersTestHelpers;
    use RefreshDatabase;

    private string $org;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->setLocale('fr');
        $this->org = $this->organization();
        foreach ([...$this->allPartnerPermissions(), 'partners.settings.manage'] as $code) {
            $this->declarePermission($code);
        }
    }

    public function test_web_settings_initializes_defaults_and_manages_categories_and_terms(): void
    {
        $manager = $this->memberWith($this->org, ['partners.settings.manage']);
        $this->actAs($manager, $this->org);

        // Premier accès : initialise automatiquement Comptant (0 j), 30 jours net, 60 jours net.
        $this->get('/espace/afree_partners/reglages')
            ->assertOk()
            ->assertSee('Réglages des partenaires')
            ->assertSee('COMPTANT')
            ->assertSee('NET30')
            ->assertSee('NET60');

        $this->assertSame(3, PaymentTerm::query()->forOrganization($this->org)->count());

        // Idempotence de EnsureDefaultPaymentTerms.
        app(EnsureDefaultPaymentTerms::class)->handle($this->org, $manager->id);
        $this->assertSame(3, PaymentTerm::query()->forOrganization($this->org)->count());

        // Création et modification d'une catégorie.
        $this->post('/espace/afree_partners/reglages/categories', ['name' => 'Écoles'])
            ->assertRedirect(route('partners.referentials.index'));
        $category = PartnerCategory::query()->forOrganization($this->org)->sole();
        $this->assertSame('Écoles', $category->name);

        $this->put('/espace/afree_partners/reglages/categories/'.$category->id, ['name' => 'Établissements scolaires', 'is_active' => '0'])
            ->assertRedirect(route('partners.referentials.index'));
        $this->assertSame('Établissements scolaires', $category->fresh()->name);
        $this->assertFalse($category->fresh()->is_active);

        // Création d'une condition de paiement.
        $this->post('/espace/afree_partners/reglages/conditions-paiement', [
            'code' => 'net45',
            'label' => '45 jours net',
            'days' => 45,
        ])->assertRedirect(route('partners.referentials.index'));

        $term = PaymentTerm::query()->forOrganization($this->org)->where('code', 'NET45')->sole();
        $this->assertSame(45, $term->days);
        $this->assertSame('NET45', $term->toSummary()->code);
    }

    public function test_api_categories_and_payment_terms_crud_and_errors(): void
    {
        $manager = $this->memberWith($this->org, ['partners.settings.manage']);
        $this->actAs($manager, $this->org);

        $cat = $this->postJson('/api/v1/partners/categories', ['name' => 'Grossistes']);
        $cat->assertCreated()->assertJsonPath('data.name', 'Grossistes');
        $catId = (string) $cat->json('data.id');
        $cat->assertHeader('Location', '/api/v1/partners/categories/'.$catId);

        // Doublon de catégorie -> 409 problem+json.
        $this->postJson('/api/v1/partners/categories', ['name' => 'Grossistes'])
            ->assertStatus(409)
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('code', 'partners.duplicate_category');

        $this->patchJson('/api/v1/partners/categories/'.$catId, ['name' => 'Grossistes papier', 'is_active' => true])
            ->assertOk()->assertJsonPath('data.name', 'Grossistes papier');

        $this->getJson('/api/v1/partners/categories')->assertOk()->assertJsonPath('meta.total', 1);

        // Conditions de paiement : création, doublon 409, délai négatif 422.
        $term = $this->postJson('/api/v1/partners/payment-terms', [
            'code' => 'net15',
            'label' => '15 jours',
            'days' => 15,
        ]);
        $term->assertCreated()->assertJsonPath('data.code', 'NET15');
        $termId = (string) $term->json('data.id');

        $this->postJson('/api/v1/partners/payment-terms', [
            'code' => 'NET15',
            'label' => 'Doublon',
            'days' => 15,
        ])->assertStatus(409)->assertJsonPath('code', 'partners.duplicate_payment_term');

        $this->postJson('/api/v1/partners/payment-terms', [
            'code' => 'BAD',
            'label' => 'Négatif',
            'days' => -5,
        ])->assertUnprocessable()->assertHeader('Content-Type', 'application/problem+json');

        $this->patchJson('/api/v1/partners/payment-terms/'.$termId, [
            'code' => 'NET15',
            'label' => '15 jours fin de semaine',
            'days' => 15,
            'is_active' => false,
        ])->assertOk()->assertJsonPath('data.is_active', false);

        $this->getJson('/api/v1/partners/payment-terms')->assertOk()->assertJsonPath('meta.total', 1);
    }

    public function test_permissions_auth_other_organization_and_referential_partial(): void
    {
        $foreignCategory = PartnerCategory::factory()->create();

        // 401 non connecté.
        $this->getJson('/api/v1/partners/categories')->assertUnauthorized();
        $this->get('/espace/afree_partners/reglages')->assertRedirect('/connexion');

        // 403 sans partners.settings.manage.
        $reader = $this->memberWith($this->org, ['partners.customer.read']);
        $this->actAs($reader, $this->org);
        $this->get('/espace/afree_partners/reglages')->assertForbidden();
        $this->getJson('/api/v1/partners/categories')->assertOk();
        $this->postJson('/api/v1/partners/categories', ['name' => 'Interdit'])->assertForbidden();

        // 404 sur une catégorie d'une autre organisation.
        $manager = $this->memberWith($this->org, ['partners.settings.manage']);
        $this->actAs($manager, $this->org);
        $this->patchJson('/api/v1/partners/categories/'.$foreignCategory->id, ['name' => 'X'])->assertNotFound();

        // Partial _champs_referentiels rend bien les listes actives de l'organisation.
        PartnerCategory::factory()->forOrganization($this->org)->create(['name' => 'Librairies']);
        PaymentTerm::factory()->forOrganization($this->org)->create(['code' => 'NET30', 'label' => '30 jours net', 'days' => 30]);

        $html = view('partners::referentiels._champs_referentiels', [
            'partner' => null,
            'organizationId' => $this->org,
        ])->render();

        $this->assertStringContainsString('Librairies', $html);
        $this->assertStringContainsString('30 jours net', $html);
    }
}
