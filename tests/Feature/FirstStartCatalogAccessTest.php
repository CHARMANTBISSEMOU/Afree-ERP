<?php

declare(strict_types=1);

namespace Tests\Feature;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Base\Tenancy\OrganizationContext;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class FirstStartCatalogAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_first_administrator_can_open_and_create_products_after_installing_catalogue(): void
    {
        $this->startAndInstallCatalogue();

        $this->get('/espace/afree_catalog/produits')->assertOk();
        $this->get('/espace/afree_catalog/nouveau-produit')->assertOk();
        $this->get('/espace/afree_catalog')->assertOk()
            ->assertDontSee('Demandez les droits Catalogue à l’administrateur de votre entreprise.');

        $other = (string) Str::uuid();
        DB::table('base_organizations')->insert(['id' => $other, 'key' => 'autre-entreprise']);
        $this->assertFalse(app(OrganizationContext::class)->permits((int) auth()->id(), $other, 'catalog.product.read'));
    }

    public function test_catalogue_repair_restores_admin_rights_without_giving_them_to_an_extension_manager(): void
    {
        $this->startAndInstallCatalogue();
        $organization = (string) DB::table('base_organizations')->where('key', 'papeterie')->value('id');
        $adminId = DB::table('base_roles')->where('code', 'admin')->value('id');
        $catalogRights = DB::table('base_permissions')->where('code', 'like', 'catalog.%')->pluck('id');

        DB::table('base_role_permissions')->where('role_id', $adminId)->whereIn('permission_id', $catalogRights)->delete();
        $this->get('/espace/afree_catalog/produits')->assertForbidden();

        $migration = require base_path('packages/afree-base/migrations/2026_12_14_235000_restore_catalog_permissions_for_admin.php');
        $migration->up();
        $migration->up();
        $this->get('/espace/afree_catalog/produits')->assertOk();
        $this->get('/espace/afree_catalog/nouveau-produit')->assertOk();

        $member = User::factory()->create();
        $membership = DB::table('base_memberships')->insertGetId(['user_id' => $member->id, 'organization_id' => $organization]);
        $role = DB::table('base_roles')->insertGetId(['code' => 'catalog_extension_manager']);
        DB::table('base_membership_roles')->insert(['membership_id' => $membership, 'role_id' => $role]);
        foreach (['afree.home.read', 'afree.modules.manage', ModuleLifecycle::permission('afree_catalog')] as $code) {
            DB::table('base_role_permissions')->insert([
                'role_id' => $role,
                'permission_id' => DB::table('base_permissions')->where('code', $code)->value('id'),
            ]);
        }

        $this->actingAs($member)->withSession(['organization_id' => $organization]);
        $this->get('/modules/afree_catalog/desinstaller')->assertOk();
        $this->get('/espace/afree_catalog')->assertOk()
            ->assertSee('Demandez les droits Catalogue à l’administrateur de votre entreprise.')
            ->assertDontSee('la personne qui administre Afree-ERP');
        $this->get('/espace/afree_catalog/produits')->assertForbidden();
        $this->get('/espace/afree_catalog/nouveau-produit')->assertForbidden();
    }

    private function startAndInstallCatalogue(): void
    {
        $this->post('/premier-demarrage', [
            'workspace' => 'papeterie',
            'name' => 'Administrateur de test',
            'email' => 'catalog-admin@example.test',
            'password' => 'mot-de-passe-fictif-97',
            'password_confirmation' => 'mot-de-passe-fictif-97',
        ])->assertRedirect('/accueil');
        $this->post('/modules/afree_catalog/installer')
            ->assertRedirect('/modules/afree_catalog/prete')->assertSessionHasNoErrors();
    }
}
