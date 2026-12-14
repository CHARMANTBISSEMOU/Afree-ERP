<?php

declare(strict_types=1);

namespace Afree\Partners\Tests\Feature\Referential;

use Afree\Base\Contracts\Events\UserDeactivated;
use Afree\Base\Identity\DeactivateOrganizationMember;
use Afree\Partners\Application\Partner\Actor;
use Afree\Partners\Application\Referential\AssignSalesRep;
use Afree\Partners\Domain\Partner\Partner;
use Afree\Partners\Infrastructure\Referential\NullUserDirectory;
use Afree\Partners\Tests\Support\PartnersTestHelpers;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Tests de bout en bout du responsable commercial sur la fiche Partenaires,
 * du repli NullUserDirectory et du retrait à la désactivation d'un utilisateur (tâche B5, PR #96).
 */
final class SalesRepTest extends TestCase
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

    public function test_null_user_directory_hides_field_on_partner_screens_without_error(): void
    {
        config()->set('partners.user_directory_fallback', false);

        $editor = $this->memberWith($this->org, $this->allPartnerPermissions());
        $this->actAs($editor, $this->org);

        // Formulaire de création : aucun champ responsable commercial affiché, aucune erreur.
        $this->get('/espace/afree_partners/nouveau-client')
            ->assertOk()
            ->assertDontSee('name="sales_rep_user_id"', false)
            ->assertDontSee('Responsable commercial');

        // Même si sales_rep_user_id est envoyé manuellement, il est ignoré.
        $this->post('/espace/afree_partners/clients', [
            'kind' => 'company',
            'name' => 'École Sans Annuaire',
            'is_customer' => '1',
            'is_supplier' => '0',
            'sales_rep_user_id' => (string) $editor->id,
        ])->assertRedirect();

        $partner = Partner::query()->forOrganization($this->org)->sole();
        $this->assertNull($partner->sales_rep_user_id);

        // Fiche détaillée et écran de modification : champ masqué, aucune erreur.
        $this->get('/espace/afree_partners/fiche/'.$partner->id)
            ->assertOk()
            ->assertDontSee('data-sales-rep-value', false);
        $this->get('/espace/afree_partners/fiche/'.$partner->id.'/modifier')
            ->assertOk()
            ->assertDontSee('name="sales_rep_user_id"', false);

        $useCase = new AssignSalesRep(new NullUserDirectory);
        $this->assertNull($useCase->handle($partner, $editor->id, new Actor($this->org, $editor->id, 'corr-1'))->fresh()->sales_rep_user_id);
    }

    public function test_partner_form_lists_active_company_users_saves_choice_and_clears_on_deactivation(): void
    {
        $editor = $this->memberWith($this->org, $this->allPartnerPermissions());
        $awa = $this->memberWith($this->org, []);
        $awa->update(['name' => 'Awa Kom', 'email' => 'awa@demo.test']);

        $inactive = $this->memberWith($this->org, []);
        $inactive->update(['name' => 'Membre Inactif', 'email' => 'inactif@demo.test']);
        DB::table('base_memberships')
            ->where('organization_id', $this->org)
            ->where('user_id', $inactive->id)
            ->update(['active' => false]);

        $otherOrg = $this->organization();
        $outsider = $this->memberWith($otherOrg, []);
        $outsider->update(['name' => 'Utilisateur Externe', 'email' => 'externe@autre.test']);

        $this->actAs($editor, $this->org);

        // 1. Le formulaire propose uniquement les utilisateurs actifs de l'entreprise.
        $this->get('/espace/afree_partners/nouveau-client')
            ->assertOk()
            ->assertSee('name="sales_rep_user_id"', false)
            ->assertSee('Awa Kom (awa@demo.test)')
            ->assertDontSee('Membre Inactif')
            ->assertDontSee('Utilisateur Externe');

        // Un utilisateur inactif ou d'une autre entreprise est refusé à l'enregistrement (422).
        $this->postJson('/espace/afree_partners/clients', [
            'kind' => 'company',
            'name' => 'Client Test',
            'is_customer' => true,
            'sales_rep_user_id' => $outsider->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('sales_rep_user_id');

        $this->postJson('/espace/afree_partners/clients', [
            'kind' => 'company',
            'name' => 'Client Test',
            'is_customer' => true,
            'sales_rep_user_id' => $inactive->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('sales_rep_user_id');

        // 2. Choisir Awa Kom, enregistrer, puis rouvrir la fiche et l'écran de modification : le choix est conservé.
        $this->post('/espace/afree_partners/clients', [
            'kind' => 'company',
            'name' => 'Papeterie Les Acacias',
            'is_customer' => '1',
            'is_supplier' => '0',
            'sales_rep_user_id' => (string) $awa->id,
        ])->assertRedirect();

        $partner = Partner::query()->forOrganization($this->org)->sole();
        $this->assertSame($awa->id, $partner->sales_rep_user_id);

        $this->get('/espace/afree_partners/fiche/'.$partner->id)
            ->assertOk()
            ->assertSee('Responsable commercial')
            ->assertSee('Awa Kom (awa@demo.test)');

        $this->get('/espace/afree_partners/fiche/'.$partner->id.'/modifier')
            ->assertOk()
            ->assertSee('value="'.$awa->id.'" selected', false);

        // 3. Appeler la vraie opération du socle et vérifier la fiche sans événement simulé.
        $admin = $this->memberWith($this->org, []);
        DB::table('base_roles')->insertOrIgnore(['code' => 'admin']);
        DB::table('base_membership_roles')->insert([
            'membership_id' => DB::table('base_memberships')->where('organization_id', $this->org)->where('user_id', $admin->id)->value('id'),
            'role_id' => DB::table('base_roles')->where('code', 'admin')->value('id'),
        ]);
        $command = app(DeactivateOrganizationMember::class);
        $this->assertTrue($command->execute($this->org, $admin->id, $awa->id));
        $this->assertFalse($command->execute($this->org, $admin->id, $awa->id));

        $this->get('/espace/afree_partners/fiche/'.$partner->id)
            ->assertOk()
            ->assertDontSee('Awa Kom (awa@demo.test)');

        $this->assertNull($partner->fresh()->sales_rep_user_id);
    }

    public function test_deactivation_listener_is_scoped_to_organization_and_idempotent(): void
    {
        $otherOrg = $this->organization();
        $salesRep = User::factory()->create();

        $p1 = Partner::factory()->forOrganization($this->org)->create(['sales_rep_user_id' => $salesRep->id]);
        $p2 = Partner::factory()->forOrganization($this->org)->create(['sales_rep_user_id' => 9999]);
        $foreign = Partner::factory()->forOrganization($otherOrg)->create(['sales_rep_user_id' => $salesRep->id]);

        $payload = new UserDeactivated($this->org, $salesRep->id);
        event($payload);

        $this->assertNull($p1->fresh()->sales_rep_user_id);
        $this->assertSame(9999, $p2->fresh()->sales_rep_user_id);
        $this->assertSame($salesRep->id, $foreign->fresh()->sales_rep_user_id);

        // Rejeu idempotent sans erreur.
        event($payload);
        $this->assertNull($p1->fresh()->sales_rep_user_id);
    }
}
