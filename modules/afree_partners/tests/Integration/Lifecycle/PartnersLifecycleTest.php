<?php

declare(strict_types=1);

namespace Afree\Partners\Tests\Integration\Lifecycle;

use Afree\Base\Modules\ExtensionFlow;
use Afree\Base\Modules\ModuleLifecycle;
use Afree\Partners\Domain\Partner\Partner;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Préfigure la recette A6 sur SQLite : le parcours réel du socle (installer, désactiver, réactiver,
 * désinstaller, réinstaller) avec le repli de permissions D3 (aucun code partners.* déclaré).
 *
 * Concepts POO / PHP utilisés :
 * - Test d'intégration : traverse plusieurs couches réelles (routes du socle, ModuleLifecycle, notre module) sans doublure.
 * - Résolution par le conteneur (app(ModuleLifecycle::class)) : on récupère le même service que l'application.
 */
final class PartnersLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private function admin(string $org): User
    {
        $user = User::factory()->create();
        $membership = DB::table('base_memberships')->insertGetId(['user_id' => $user->id, 'organization_id' => $org]);
        $role = DB::table('base_roles')->where('code', 'admin')->value('id') ?? DB::table('base_roles')->insertGetId(['code' => 'admin']);
        DB::table('base_membership_roles')->insert(['membership_id' => $membership, 'role_id' => $role]);
        foreach (['afree.home.read', 'afree.modules.manage'] as $code) {
            DB::table('base_permissions')->insertOrIgnore(['code' => $code]);
            DB::table('base_role_permissions')->insertOrIgnore(['role_id' => $role, 'permission_id' => DB::table('base_permissions')->where('code', $code)->value('id')]);
        }

        return $user;
    }

    public function test_install_deactivate_reactivate_uninstall_keep_the_data(): void
    {
        $org = (string) Str::uuid();
        DB::table('base_organizations')->insert(['id' => $org, 'key' => (string) Str::uuid()]);
        $this->actingAs($this->admin($org))->withSession(['organization_id' => $org]);
        $lifecycle = app(ModuleLifecycle::class);

        $this->get('/espace/afree_partners/nouveau-client')->assertNotFound();
        $this->post('/modules/afree_partners/installer')->assertRedirect('/modules/afree_partners/prete');
        $this->assertSame('active', $lifecycle->entries($org)['afree_partners']['state']);

        $this->post('/espace/afree_partners/clients', ['kind' => 'company', 'name' => 'Papeterie du Centre', 'is_customer' => '1', 'is_supplier' => '0', 'tax_id' => 'P42']);
        $partner = Partner::query()->forOrganization($org)->sole();
        $this->get('/espace/afree_partners/fiche/'.$partner->id)->assertOk()->assertSee('Papeterie du Centre');

        $lifecycle->apply($org, 'afree_partners', 'deactivate');
        $this->get('/espace/afree_partners/fiche/'.$partner->id)->assertNotFound();
        $lifecycle->apply($org, 'afree_partners', 'activate');
        $this->get('/espace/afree_partners/fiche/'.$partner->id)->assertOk()->assertSee('Papeterie du Centre');

        $flow = app(ExtensionFlow::class);
        $stamp = $flow->fingerprint($org, $flow->removalPlan('afree_partners', $lifecycle->entries($org)));
        $this->post('/modules/afree_partners/desinstaller', ['stamp' => $stamp, 'confirmed' => '1'])->assertRedirect('/modules');
        $this->get('/espace/afree_partners/fiche/'.$partner->id)->assertNotFound();
        $this->assertSame(1, Partner::query()->count(), 'Désinstaller ne doit supprimer aucune donnée.');

        $this->post('/modules/afree_partners/installer')->assertRedirect('/modules/afree_partners/prete');
        $this->get('/espace/afree_partners/fiche/'.$partner->id)->assertOk()->assertSee($partner->reference);
    }
}
