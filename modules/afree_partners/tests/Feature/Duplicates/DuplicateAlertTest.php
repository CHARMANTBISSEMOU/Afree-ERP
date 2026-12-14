<?php

declare(strict_types=1);

namespace Afree\Partners\Tests\Feature\Duplicates;

use Afree\Partners\Domain\Partner\Partner;
use Afree\Partners\Tests\Support\PartnersTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Tâche D2 : l'alerte « doublon possible » affichée sur la fiche, selon les droits de lecture.
 *
 * Concepts POO / PHP utilisés :
 * - Traits RefreshDatabase et PartnersTestHelpers : base vide pour chaque test et méthodes d'aide partagées (organisation, membre, droits).
 * - Test de bout en bout : la requête HTTP traverse routes, droits, contrôleur et vue.
 */
final class DuplicateAlertTest extends TestCase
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

    public function test_record_page_shows_the_duplicate_alert_with_reasons(): void
    {
        $partner = Partner::factory()->forOrganization($this->org)->create(['name' => 'École Les Acacias', 'email' => 'contact@acacias.test']);
        $other = Partner::factory()->forOrganization($this->org)->create(['name' => 'Ecole les acacias SARL', 'email' => 'contact@acacias.test']);
        $this->actAs($this->memberWith($this->org, ['partners.customer.read']), $this->org);

        $this->get('/espace/afree_partners/fiche/'.$partner->id)->assertOk()
            ->assertSee('data-testid="duplicate-alert"', false)
            ->assertSee('Doublon possible détecté')
            ->assertSee('Ecole les acacias SARL')
            ->assertSee($other->reference)
            ->assertSee('même e-mail, nom proche');
    }

    public function test_no_alert_when_nothing_looks_alike(): void
    {
        $partner = Partner::factory()->forOrganization($this->org)->create(['name' => 'Alpha Services', 'email' => 'a@alpha.test']);
        Partner::factory()->forOrganization($this->org)->create(['name' => 'Boulangerie Du Port', 'email' => 'b@port.test']);
        $this->actAs($this->memberWith($this->org, ['partners.customer.read']), $this->org);

        $this->get('/espace/afree_partners/fiche/'.$partner->id)->assertOk()->assertDontSee('data-testid="duplicate-alert"', false);
    }

    public function test_alert_hides_partners_the_user_cannot_read(): void
    {
        $supplier = Partner::factory()->supplier()->forOrganization($this->org)->create(['name' => 'Alpha Services', 'email' => 'meme@mail.test']);
        Partner::factory()->forOrganization($this->org)->create(['name' => 'Beta Clients', 'email' => 'meme@mail.test']);

        $this->actAs($this->memberWith($this->org, ['partners.supplier.read']), $this->org);
        $this->get('/espace/afree_partners/fiche/'.$supplier->id)->assertOk()
            ->assertDontSee('data-testid="duplicate-alert"', false)
            ->assertDontSee('Beta Clients');

        $this->actAs($this->memberWith($this->org, ['partners.supplier.read', 'partners.customer.read']), $this->org);
        $this->get('/espace/afree_partners/fiche/'.$supplier->id)->assertOk()
            ->assertSee('data-testid="duplicate-alert"', false)
            ->assertSee('Beta Clients');
    }

    public function test_unreadable_matches_do_not_use_the_visible_result_limit(): void
    {
        $email = 'communs@example.invalid';
        $current = Partner::factory()->supplier()->forOrganization($this->org)->create([
            'name' => 'Zoulou Maritime', 'email' => $email, 'phone' => null,
        ]);
        $visible = Partner::factory()->supplier()->forOrganization($this->org)->create([
            'name' => 'ZZZ Transport', 'email' => $email, 'phone' => null,
        ]);

        for ($i = 0; $i < 50; $i++) {
            Partner::factory()->forOrganization($this->org)->create([
                'name' => sprintf('A-client %03d', $i), 'email' => $email, 'phone' => null,
            ]);
        }

        $this->actAs($this->memberWith($this->org, ['partners.supplier.read']), $this->org);
        $this->get('/espace/afree_partners/fiche/'.$current->id)->assertOk()
            ->assertSee('data-testid="duplicate-alert"', false)
            ->assertSee($visible->reference)
            ->assertDontSee('A-client 000');
    }

    public function test_alert_never_mentions_another_organization(): void
    {
        $partner = Partner::factory()->forOrganization($this->org)->create(['name' => 'Alpha Services', 'email' => 'meme@mail.test']);
        Partner::factory()->create(['name' => 'Alpha Services', 'email' => 'meme@mail.test']);
        $this->actAs($this->memberWith($this->org, ['partners.customer.read']), $this->org);

        $this->get('/espace/afree_partners/fiche/'.$partner->id)->assertOk()->assertDontSee('data-testid="duplicate-alert"', false);
    }

    public function test_alert_text_follows_the_locale(): void
    {
        $partner = Partner::factory()->forOrganization($this->org)->create(['name' => 'Alpha Services', 'email' => 'meme@mail.test']);
        Partner::factory()->forOrganization($this->org)->create(['name' => 'Beta Clients', 'email' => 'meme@mail.test']);
        $this->actAs($this->memberWith($this->org, ['partners.customer.read']), $this->org);
        $this->app->setLocale('en');

        $this->get('/espace/afree_partners/fiche/'.$partner->id)->assertOk()->assertSee('Possible duplicate found')->assertSee('same e-mail');
    }
}
