<?php

declare(strict_types=1);

namespace Tests\Feature;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Base\Security\RequireActiveOrganization;
use Afree\Base\Tenancy\OrganizationContext;
use Afree\Base\Ui\UiExtension;
use Afree\Base\Ui\UiExtensionRegistry;
use App\Models\User;
use DomainException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Tests d'acceptation du contrat d'extension d'interface (section 4 et 7.3 du cahier Groupe 1) :
 * un module fictif inconnu du socle déclare une route, un menu et un onglet sur
 * `organization.profile.tabs`, puis disparaît proprement à la désactivation sans perdre ses données.
 */
final class UiExtensionsTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Schema::dropIfExists('demo_docs_items');
        parent::tearDown();
    }

    private function workspace(string $key): string
    {
        $id = (string) Str::uuid();
        DB::table('base_organizations')->insert(['id' => $id, 'key' => $key]);

        return $id;
    }

    private function account(string $orgId, string $role, array $permissions = []): User
    {
        $user = User::factory()->create();
        $membershipId = DB::table('base_memberships')->insertGetId([
            'user_id' => $user->id,
            'organization_id' => $orgId,
        ]);

        DB::table('base_roles')->insertOrIgnore(['code' => $role]);
        $roleId = (int) DB::table('base_roles')->where('code', $role)->value('id');
        DB::table('base_membership_roles')->insert([
            'membership_id' => $membershipId,
            'role_id' => $roleId,
        ]);

        foreach ($permissions as $code) {
            DB::table('base_permissions')->insertOrIgnore(['code' => $code]);
            $permId = (int) DB::table('base_permissions')->where('code', $code)->value('id');
            DB::table('base_role_permissions')->insertOrIgnore([
                'role_id' => $roleId,
                'permission_id' => $permId,
            ]);
        }

        return $user;
    }

    public function test_unknown_fixture_module_adds_menu_and_org_tab_then_hides_on_deactivation_while_preserving_data(): void
    {
        $orgId = $this->workspace('papeterie-ui');
        $authorized = $this->account($orgId, 'gestionnaire', [
            'afree.home.read',
            'org.profil.lire',
            'demo_docs.doc.read',
        ]);
        $unauthorized = $this->account($orgId, 'invite-limite', [
            'afree.home.read',
            'org.profil.lire',
        ]);

        // 1. Table métier du module fictif + donnée persistée.
        Schema::create('demo_docs_items', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('organization_id');
            $table->string('title');
        });
        DB::table('demo_docs_items')->insert([
            'id' => (string) Str::uuid(),
            'organization_id' => $orgId,
            'title' => 'Statuts officiels',
        ]);

        // 2. Route du module fictif protégée par état actif + permission.
        Route::middleware(['web', 'auth', RequireActiveOrganization::class])
            ->get('/demo-docs/documents', function (Request $request) {
                $org = (string) $request->attributes->get('organization_id');
                $uid = (int) $request->user()->id;
                $active = in_array('afree_demo_docs', app(ModuleLifecycle::class)->activeModuleIds($org), true);
                abort_unless($active, 404);
                abort_unless(app(OrganizationContext::class)->permits($uid, $org, 'demo_docs.doc.read'), 403);

                return response('Espace Documents fictif', 200);
            })->name('demo_docs.index');
        Route::getRoutes()->refreshNameLookups();

        // 3. Manifeste du module fictif déclaré au registre sans modifier le socle.
        $registry = $this->app->make(UiExtensionRegistry::class);
        $registry->ensureDiscovered();
        $registry->registerManifest([
            'id' => 'afree_demo_docs',
            'name' => 'Documents démo',
            'version' => '1.0.0',
            'table_prefix' => 'demo_docs_',
            'dependencies' => ['required' => ['afree_base' => '^1.0']],
            'menus' => [
                [
                    'id' => 'demo_docs.menu.main',
                    'label' => 'Documents',
                    'route' => 'demo_docs.index',
                    'permission' => 'demo_docs.doc.read',
                    'order' => 15,
                ],
            ],
            'ui_extensions' => [
                [
                    'target' => 'organization.profile.tabs',
                    'id' => 'demo_docs.org.documents',
                    'label' => 'Documents',
                    'route' => 'demo_docs.index',
                    'permission' => 'demo_docs.doc.read',
                    'order' => 10,
                ],
            ],
        ]);

        // 4. Module activé pour l'organisation : visible pour le compte autorisé, caché/refusé pour le non autorisé.
        DB::table('base_module_installations')->insert([
            'organization_id' => $orgId,
            'module_id' => 'afree_demo_docs',
            'state' => 'active',
        ]);

        $this->actingAs($authorized)->withSession(['organization_id' => $orgId])
            ->get('/organisation/profil')
            ->assertOk()
            ->assertSee('data-ui-slot="organization.profile.tabs"', false)
            ->assertSee('data-ui-ext="demo_docs.org.documents"', false)
            ->assertSee('data-ui-menu="demo_docs.menu.main"', false)
            ->assertSee('Documents');

        $this->actingAs($authorized)->withSession(['organization_id' => $orgId])
            ->get('/demo-docs/documents')
            ->assertOk()
            ->assertSee('Espace Documents fictif');

        $this->actingAs($unauthorized)->withSession(['organization_id' => $orgId])
            ->get('/organisation/profil')
            ->assertOk()
            ->assertDontSee('data-ui-ext="demo_docs.org.documents"', false)
            ->assertDontSee('data-ui-menu="demo_docs.menu.main"', false);

        $this->actingAs($unauthorized)->withSession(['organization_id' => $orgId])
            ->get('/demo-docs/documents')
            ->assertForbidden();

        // 5. Désactivation : menu et onglet disparaissent, route bloquée, mais données et profil conservés.
        DB::table('base_module_installations')
            ->where('organization_id', $orgId)
            ->where('module_id', 'afree_demo_docs')
            ->update(['state' => 'inactive']);

        $this->actingAs($authorized)->withSession(['organization_id' => $orgId])
            ->get('/organisation/profil')
            ->assertOk()
            ->assertDontSee('data-ui-ext="demo_docs.org.documents"', false)
            ->assertDontSee('data-ui-menu="demo_docs.menu.main"', false);

        $this->actingAs($authorized)->withSession(['organization_id' => $orgId])
            ->get('/demo-docs/documents')
            ->assertNotFound();

        $this->assertDatabaseHas('demo_docs_items', [
            'organization_id' => $orgId,
            'title' => 'Statuts officiels',
        ]);
    }

    public function test_registry_rejects_conflicting_extension_ids(): void
    {
        $registry = $this->app->make(UiExtensionRegistry::class);
        $registry->reset();

        $registry->registerExtension(new UiExtension(
            moduleId: 'afree_a',
            id: 'shared.tab.conflict',
            target: 'organization.profile.tabs',
            label: 'Onglet A',
            route: 'afree.home',
        ));

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('shared.tab.conflict');

        $registry->registerExtension(new UiExtension(
            moduleId: 'afree_b',
            id: 'shared.tab.conflict',
            target: 'organization.profile.tabs',
            label: 'Onglet B',
            route: 'afree.home',
        ));
    }

    public function test_registry_rejects_unknown_route_for_active_extension(): void
    {
        $orgId = $this->workspace('route-inconnue');
        $admin = $this->account($orgId, 'admin');

        $registry = $this->app->make(UiExtensionRegistry::class);
        $registry->reset();
        $registry->registerExtension(new UiExtension(
            moduleId: 'afree_broken',
            id: 'broken.org.tab',
            target: 'organization.profile.tabs',
            label: 'Cassé',
            route: 'route.qui.nexiste.pas',
        ));

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('route.qui.nexiste.pas');

        $registry->extensionsFor('organization.profile.tabs', $admin->id, $orgId, ['afree_broken']);
    }

    public function test_extensions_are_sorted_by_order_and_absent_host_targets_are_ignored(): void
    {
        $orgId = $this->workspace('tri-extensions');
        $admin = $this->account($orgId, 'admin');

        $registry = $this->app->make(UiExtensionRegistry::class);
        $registry->reset();
        $registry->registerExtension(new UiExtension(
            moduleId: 'afree_mod',
            id: 'mod.second',
            target: 'organization.profile.tabs',
            label: 'Deuxième',
            route: 'afree.home',
            order: 20,
        ));
        $registry->registerExtension(new UiExtension(
            moduleId: 'afree_mod',
            id: 'mod.first',
            target: 'organization.profile.tabs',
            label: 'Premier',
            route: 'afree.home',
            order: 5,
        ));
        $registry->registerExtension(new UiExtension(
            moduleId: 'afree_mod',
            id: 'mod.ghost',
            target: 'absent.screen.tabs',
            label: 'Cible absente',
            route: 'afree.home',
            order: 1,
        ));

        $tabs = $registry->extensionsFor('organization.profile.tabs', $admin->id, $orgId, ['afree_mod']);

        $this->assertCount(2, $tabs);
        $this->assertSame(['mod.first', 'mod.second'], array_map(static fn (UiExtension $e): string => $e->id, $tabs));
    }

    public function test_real_partners_module_renders_clients_and_suppliers_only_once_with_same_permissions(): void
    {
        $orgId = $this->workspace('papeterie-partners-nav');
        $admin = $this->account($orgId, 'admin', [
            'afree.home.read',
            'org.profil.lire',
            'afree.modules.afree_partners.read',
            'partners.customer.read',
            'partners.supplier.read',
        ]);
        $customersOnly = $this->account($orgId, 'commercial-clients', [
            'afree.home.read',
            'org.profil.lire',
            'afree.modules.afree_partners.read',
            'partners.customer.read',
        ]);
        $noPartnerPerms = $this->account($orgId, 'lecteur-base', [
            'afree.home.read',
            'org.profil.lire',
            'afree.modules.afree_partners.read',
        ]);

        DB::table('base_module_installations')->insert([
            'organization_id' => $orgId,
            'module_id' => 'afree_partners',
            'state' => 'active',
        ]);

        // 1. Admin : Clients et Fournisseurs apparaissent chacun exactement UNE seule fois dans la barre latérale.
        $adminHtml = $this->actingAs($admin)->withSession(['organization_id' => $orgId])
            ->get('/organisation/profil')
            ->assertOk()
            ->getContent();
        $adminNav = $this->extractSidebarNav($adminHtml);

        $this->assertSame(1, substr_count($adminNav, '/espace/afree_partners/clients'));
        $this->assertSame(1, substr_count($adminNav, '/espace/afree_partners/fournisseurs'));
        $this->assertMatchesRegularExpression('/<details[^>]*data-nav-section="relation-client"[^>]*>\s*<summary>.*?Relation client<\/span>.*?<\/summary>(?:(?!data-nav-section=).)*?data-ui-menu="partners\.customers"[^>]*>\s*<img class="afree-photo-icon"[^>]*onglets\/clients\.webp[^>]*width="24"[^>]*height="24"/s', $adminNav);
        $this->assertMatchesRegularExpression('/<details[^>]*data-nav-section="achats-stocks"[^>]*>\s*<summary>.*?Achats et stocks<\/span>.*?<\/summary>(?:(?!data-nav-section=).)*?data-ui-menu="partners\.suppliers"[^>]*>\s*<img class="afree-photo-icon"[^>]*onglets\/fournisseurs\.webp[^>]*width="24"[^>]*height="24"/s', $adminNav);
        $this->assertStringNotContainsString('data-ui-menus', $adminNav);
        $this->assertStringNotContainsString('Ajouter un client', $adminNav);
        $this->assertStringNotContainsString('Ajouter un fournisseur', $adminNav);

        // 2. Compte autorisé uniquement sur Clients : 1 fois Clients, 0 fois Fournisseurs.
        $clientsHtml = $this->actingAs($customersOnly)->withSession(['organization_id' => $orgId])
            ->get('/organisation/profil')
            ->assertOk()
            ->getContent();
        $clientsNav = $this->extractSidebarNav($clientsHtml);

        $this->assertSame(1, substr_count($clientsNav, '/espace/afree_partners/clients'));
        $this->assertSame(0, substr_count($clientsNav, '/espace/afree_partners/fournisseurs'));

        // 3. Compte sans permission métier Partenaires : ni Clients ni Fournisseurs dans la barre latérale.
        $noneHtml = $this->actingAs($noPartnerPerms)->withSession(['organization_id' => $orgId])
            ->get('/organisation/profil')
            ->assertOk()
            ->getContent();
        $noneNav = $this->extractSidebarNav($noneHtml);

        $this->assertSame(0, substr_count($noneNav, '/espace/afree_partners/clients'));
        $this->assertSame(0, substr_count($noneNav, '/espace/afree_partners/fournisseurs'));
    }

    public function test_registry_rejects_unknown_route_for_active_menu(): void
    {
        $orgId = $this->workspace('menu-route-inconnue');
        $admin = $this->account($orgId, 'admin');

        $registry = $this->app->make(UiExtensionRegistry::class);
        $registry->reset();
        $registry->registerManifest([
            'id' => 'afree_broken_menu',
            'menus' => [
                [
                    'id' => 'broken.menu.main',
                    'label' => 'Menu cassé',
                    'route' => 'menu.route.qui.nexiste.pas',
                ],
            ],
        ]);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('menu.route.qui.nexiste.pas');

        $registry->menusFor($admin->id, $orgId, ['afree_broken_menu']);
    }

    public function test_nested_menus_render_recursively_across_three_levels(): void
    {
        $orgId = $this->workspace('menu-imbrique');
        $admin = $this->account($orgId, 'admin', ['afree.home.read', 'org.profil.lire']);

        Route::middleware(['web', 'auth', RequireActiveOrganization::class])
            ->get('/demo-nested/leaf', fn () => response('Feuille', 200))
            ->name('demo_nested.leaf');
        Route::getRoutes()->refreshNameLookups();

        $registry = $this->app->make(UiExtensionRegistry::class);
        $registry->ensureDiscovered();
        $registry->registerManifest([
            'id' => 'afree_nested',
            'menus' => [
                [
                    'id' => 'nested.root',
                    'label' => 'Niveau 1',
                    'order' => 10,
                    'children' => [
                        [
                            'id' => 'nested.mid',
                            'label' => 'Niveau 2',
                            'order' => 10,
                            'children' => [
                                [
                                    'id' => 'nested.leaf',
                                    'label' => 'Niveau 3',
                                    'route' => 'demo_nested.leaf',
                                    'order' => 10,
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ]);

        DB::table('base_module_installations')->insert([
            'organization_id' => $orgId,
            'module_id' => 'afree_nested',
            'state' => 'active',
        ]);

        $html = $this->actingAs($admin)->withSession(['organization_id' => $orgId])
            ->get('/organisation/profil')
            ->assertOk()
            ->getContent();
        $nav = $this->extractSidebarNav($html);

        $this->assertStringContainsString('data-ui-menu="nested.root"', $nav);
        $this->assertStringContainsString('data-ui-menu="nested.mid"', $nav);
        $this->assertStringContainsString('data-ui-menu="nested.leaf"', $nav);
        $this->assertStringContainsString('Niveau 3', $nav);
    }

    private function extractSidebarNav(string $html): string
    {
        $this->assertMatchesRegularExpression('/<nav aria-label="Navigation principale"[^>]*>.*?<\/nav>/s', $html);
        preg_match('/<nav aria-label="Navigation principale"[^>]*>.*?<\/nav>/s', $html, $matches);

        return $matches[0];
    }
}
