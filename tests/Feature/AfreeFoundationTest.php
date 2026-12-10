<?php
declare(strict_types=1);
namespace Tests\Feature;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;
final class AfreeFoundationTest extends TestCase
{
    use RefreshDatabase;
    public function test_guest_sees_login_and_not_workspace(): void
    {
        $account = User::factory()->create();
        $this->get('/')->assertRedirect('/connexion');
        $this->get('/connexion')->assertOk()->assertSee('Afree-ERP');
        $this->get('/accueil')->assertRedirect('/connexion');
    }
    public function test_real_session_and_permission_are_scoped_to_membership(): void
    {
        $u=User::factory()->create();
        $x=(string)Str::uuid(); $y=(string)Str::uuid();
        DB::table('base_organizations')->insert([['id'=>$x,'key'=>'papeterie'],['id'=>$y,'key'=>'seconde']]);
        $m=DB::table('base_memberships')->insertGetId(['user_id'=>$u->id,'organization_id'=>$x]);
        $r=DB::table('base_roles')->insertGetId(['code'=>'member']);
        $p=DB::table('base_permissions')->insertGetId(['code'=>'afree.home.read']);
        DB::table('base_membership_roles')->insert(['membership_id'=>$m,'role_id'=>$r]);
        DB::table('base_role_permissions')->insert(['role_id'=>$r,'permission_id'=>$p]);
        $this->post('/connexion',['email'=>$u->email,'password'=>'password'])->assertRedirect('/accueil')->assertSessionHas('organization_id',$x);
        $this->get('/accueil')->assertOk();
        $this->withSession(['organization_id'=>$y])->get('/accueil')->assertForbidden();
        $this->withSession(['organization_id'=>$x])->post('/deconnexion')->assertRedirect('/connexion');
        $this->assertGuest();
    }
    public function test_a_membership_without_permission_cannot_open_workspace(): void
    {
        $u=User::factory()->create();
        $id=(string)Str::uuid();
        DB::table('base_organizations')->insert(['id'=>$id,'key'=>'ecole']);
        DB::table('base_memberships')->insert(['user_id'=>$u->id,'organization_id'=>$id]);
        $this->actingAs($u)->withSession(['organization_id'=>$id])->get('/accueil')->assertForbidden();
    }
}
