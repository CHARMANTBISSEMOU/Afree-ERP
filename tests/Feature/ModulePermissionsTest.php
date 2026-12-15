<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ModulePermissionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_console_initialized_admin_gets_installed_module_business_permissions(): void
    {
        $this->artisan('afree:initialiser',['entreprise'=>'atelier','email'=>'admin@example.test'])
            ->expectsQuestion('Mot de passe (12 caractères minimum)','mot-de-passe-fictif-2026')
            ->expectsQuestion('Confirmez le mot de passe','mot-de-passe-fictif-2026')
            ->assertSuccessful();

        $user = \App\Models\User::whereEmail('admin@example.test')->firstOrFail();
        $org = DB::table('base_organizations')->where('key','atelier')->value('id');
        $other = (string) \Illuminate\Support\Str::uuid();
        DB::table('base_organizations')->insert(['id'=>$other,'key'=>'autre']);
        $context = app(\Afree\Base\Tenancy\OrganizationContext::class);
        $this->assertFalse($context->permits((int) $user->id,$other,'partners.customer.read'));
        $this->actingAs($user)->withSession(['organization_id'=>$org]);
        $this->post('/modules/afree_hr/installer')->assertRedirect('/modules/afree_hr/prete');
        $this->get('/espace/afree_hr/employees')->assertOk();

        $member = \App\Models\User::factory()->create();
        $membership = DB::table('base_memberships')->insertGetId(['user_id'=>$member->id,'organization_id'=>$org]);
        $role = DB::table('base_roles')->insertGetId(['code'=>'extension-manager']);
        DB::table('base_membership_roles')->insert(['membership_id'=>$membership,'role_id'=>$role]);
        foreach (['afree.modules.manage','afree.modules.afree_hr.read'] as $code) {
            DB::table('base_role_permissions')->insert([
                'role_id'=>$role,'permission_id'=>DB::table('base_permissions')->where('code',$code)->value('id'),
            ]);
        }
        $this->actingAs($member)->withSession(['organization_id'=>$org]);
        $this->get('/espace/afree_hr/employees')->assertForbidden();
        $this->get('/espace/afree_hr/leaves')->assertForbidden();
    }

    public function test_web_initialized_admin_gets_same_hr_access(): void
    {
        $this->post('/premier-demarrage',[
            'workspace'=>'atelier','name'=>'Administrateur de test','email'=>'admin@example.test',
            'password'=>'mot-de-passe-fictif-2026','password_confirmation'=>'mot-de-passe-fictif-2026',
        ])->assertRedirect('/accueil');
        $this->post('/modules/afree_hr/installer')->assertRedirect('/modules/afree_hr/prete');
        $this->get('/espace/afree_hr/employees')->assertOk();
        $this->get('/espace/afree_hr/leaves')->assertOk()
            ->assertSee('Votre compte n’est lié à aucun dossier du personnel.')
            ->assertDontSee('Envoyer la demande')
            ->assertDontSee('Demandes de mon équipe à traiter');
    }

    public function test_manifest_permissions_are_registered_once_and_granted_to_admin(): void
    {
        $this->artisan('afree:modules:permissions')->assertSuccessful();
        $this->artisan('afree:modules:permissions')->assertSuccessful();

        $admin = DB::table('base_roles')->where('code', 'admin')->value('id');
        foreach (['partners.customer.read', 'org.profil.modifier'] as $code) {
            $this->assertSame(1, DB::table('base_permissions')->where('code', $code)->count());
            $this->assertDatabaseHas('base_role_permissions', [
                'role_id' => $admin,
                'permission_id' => DB::table('base_permissions')->where('code', $code)->value('id'),
            ]);
        }
    }
}
