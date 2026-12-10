<?php
declare(strict_types=1);
namespace Tests\Feature;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;
final class ProfileSettingsTest extends TestCase
{
    use RefreshDatabase;
    public function test_profile_saves_only_own_contacts_and_preferences(): void
    {
        $user=User::factory()->create(['name'=>'Charles']);
        $other=User::factory()->create();
        $org=(string)Str::uuid();
        DB::table('base_organizations')->insert(['id'=>$org,'key'=>'papeterie']);
        $m=DB::table('base_memberships')->insertGetId(['user_id'=>$user->id,'organization_id'=>$org]);
        $role=DB::table('base_roles')->insertGetId(['code'=>'member']);
        DB::table('base_membership_roles')->insert(['membership_id'=>$m,'role_id'=>$role]);
        $this->get('/profil/parametres')->assertRedirect('/connexion');
        $this->actingAs($user)->withSession(['organization_id'=>$org]);
        $this->get('/profil/parametres')->assertOk()->assertSee('Membre')->assertSee('Téléphone');
        $this->from('/profil/parametres')->post('/profil/parametres',['email'=>'autre@example.org'])
            ->assertSessionHasErrors('current_password');
        $this->post('/profil/parametres',['email'=>$other->email,'current_password'=>'password'])->assertSessionHasErrors('email');
        $this->post('/profil/parametres',['email'=>'charles@example.org','current_password'=>'password',
            'contact_phone'=>'+237 600 00 00 00','email_notifications'=>'1','role'=>'admin','user_id'=>$other->id])
            ->assertRedirect('/profil/parametres')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('base_users',['id'=>$user->id,'email'=>'charles@example.org','contact_phone'=>'+237600000000','email_notifications'=>true,'email_verified_at'=>null]);
        $this->assertDatabaseHas('base_users',['id'=>$other->id,'email'=>$other->email,'contact_phone'=>null]);
        $this->assertDatabaseHas('base_membership_roles',['membership_id'=>$m,'role_id'=>$role]);
        $this->get('/profil/parametres')->assertOk()->assertSee('charles@example.org')->assertSee('+237600000000')->assertSee('Membre');
    }
}
