<?php
declare(strict_types=1);
namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class OrganizationProfileTest extends TestCase
{
    use RefreshDatabase;

    private function workspace(string $key): string
    {
        $id=(string) Str::uuid();
        DB::table('base_organizations')->insert(['id'=>$id,'key'=>$key]);
        return $id;
    }

    private function account(string $org, string $role): User
    {
        $user=User::factory()->create();
        $membership=DB::table('base_memberships')->insertGetId(['user_id'=>$user->id,'organization_id'=>$org]);
        DB::table('base_roles')->insertOrIgnore(['code'=>$role]);
        $roleId=DB::table('base_roles')->where('code',$role)->value('id');
        DB::table('base_membership_roles')->insert(['membership_id'=>$membership,'role_id'=>$roleId]);
        return $user;
    }

    public function test_admin_can_save_and_reload_the_profile_with_maps_and_suggestions(): void
    {
        $org=$this->workspace('papeterie-demo');
        $this->actingAs($this->account($org,'admin'))->withSession(['organization_id'=>$org]);
        $url='/organisation/profil';
        $this->followingRedirects()->get('/espace/afree_org')->assertOk()->assertSee('Raison sociale')->assertSee('org-pays-list')->assertSee('Choisir sur la carte');
        $this->from($url)->put($url,['raison_sociale'=>'Papeterie du Centre','devise'=>'XAF','latitude'=>'3.86'])
            ->assertSessionHasErrors('longitude');
        $this->assertDatabaseCount('org_profils',0);
        $this->put($url,['raison_sociale'=>'Papeterie du Centre','devise'=>'XAF','pays'=>'Cameroun','ville'=>'Yaoundé',
            'numero_identification'=>'DEMO-1','courriel'=>'contact@example.test','latitude'=>'3.866700','longitude'=>'11.516700'])
            ->assertRedirect($url)->assertSessionHasNoErrors();
        $this->get($url)->assertOk()->assertSee('Papeterie du Centre')->assertSee('Yaoundé')->assertSee('11.5167');
        $this->assertDatabaseHas('org_profils',['organization_id'=>$org,'raison_sociale'=>'Papeterie du Centre','devise'=>'XAF']);
        $this->from($url)->put($url,['raison_sociale'=>'Papeterie du Centre','devise'=>'XAF','logo'=>UploadedFile::fake()->create('logo.svg',5,'image/svg+xml')])
            ->assertSessionHasErrors('logo');
        $pixel=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/Z1sAAAAASUVORK5CYII=');
        $this->put($url,['raison_sociale'=>'Papeterie du Centre','devise'=>'XAF','logo'=>UploadedFile::fake()->createWithContent('logo.png',$pixel)])
            ->assertRedirect($url)->assertSessionHasNoErrors();
        $this->get('/organisation/logo')->assertOk()->assertHeader('Content-Type','image/png');
        $this->put($url,['raison_sociale'=>'Papeterie du Centre','devise'=>'XAF','retirer_logo'=>'1'])->assertRedirect($url)->assertSessionHasNoErrors();
        $this->get('/organisation/logo')->assertNotFound();
        $this->assertDatabaseCount('org_profils',1);
    }

    public function test_read_only_and_cross_company_requests_cannot_change_or_see_private_profiles(): void
    {
        $a=$this->workspace('atelier-a');
        $b=$this->workspace('atelier-b');
        $admin=$this->account($a,'admin');
        $reader=$this->account($a,'lecteur');
        $rid=DB::table('base_roles')->where('code','lecteur')->value('id');
        $pid=DB::table('base_permissions')->where('code','org.profil.lire')->value('id');
        DB::table('base_role_permissions')->insert(['role_id'=>$rid,'permission_id'=>$pid]);
        $this->actingAs($admin)->withSession(['organization_id'=>$a])->put('/organisation/profil',[
            'raison_sociale'=>'Atelier A','devise'=>'XAF','organization_id'=>$b,
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('org_profils',['organization_id'=>$b]);
        $this->actingAs($reader)->withSession(['organization_id'=>$a]);
        $this->get('/organisation/profil')->assertOk()->assertSee('Atelier A')->assertDontSee('Enregistrer la fiche');
        $this->put('/organisation/profil',['raison_sociale'=>'Autre','devise'=>'XAF'])->assertForbidden();
        $this->withSession(['organization_id'=>$b])->get('/organisation/profil')->assertForbidden();
        $this->assertDatabaseHas('org_profils',['organization_id'=>$a,'raison_sociale'=>'Atelier A']);
    }


    public function test_address_lookup_requires_edit_access_and_translates_the_selected_point(): void
    {
        $org=$this->workspace('carte-demo');
        $url='/organisation/profil/adresse-depuis-la-carte';
        \Illuminate\Support\Facades\Http::preventStrayRequests();
        \Illuminate\Support\Facades\Http::fake([
            'https://photon.komoot.io/reverse*'=>\Illuminate\Support\Facades\Http::response([
                'features'=>[['properties'=>[
                    'country'=>'Cameroun','city'=>'Yaoundé','housenumber'=>'12',
                    'street'=>'Rue de démonstration','district'=>'Centre',
                ]]],
            ]),
        ]);
        $point=['latitude'=>3.86,'longitude'=>11.52];
        $this->actingAs($this->account($org,'lecteur'))->withSession(['organization_id'=>$org]);
        $this->postJson($url,$point)->assertForbidden();
        \Illuminate\Support\Facades\Http::assertNothingSent();
        $this->actingAs($this->account($org,'admin'))->withSession(['organization_id'=>$org]);
        $this->postJson($url,['latitude'=>91,'longitude'=>11])->assertUnprocessable();
        \Illuminate\Support\Facades\Http::assertNothingSent();
        $this->postJson($url,$point)->assertOk()
            ->assertExactJson(['pays'=>'Cameroun','ville'=>'Yaoundé','adresse'=>'12 Rue de démonstration, Centre']);
        \Illuminate\Support\Facades\Http::assertSentCount(1);
        \Illuminate\Support\Facades\Http::assertSent(fn ($r) => (float)$r['lat']===3.86 && (float)$r['lon']===11.52);
        $this->assertDatabaseCount('org_profils', 0);
        $this->get('/organisation/profil')->assertOk()->assertDontSee('Aperçu du centre-ville')->assertSee('Choisir sur la carte');
    }

}
