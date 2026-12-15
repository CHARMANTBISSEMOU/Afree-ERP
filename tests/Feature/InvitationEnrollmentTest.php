<?php
declare(strict_types=1);
namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class InvitationEnrollmentTest extends TestCase
{
    use RefreshDatabase;
    private function account(string $role): array
    {
        $user=User::factory()->create();
        $org=(string)Str::uuid();
        DB::table('base_organizations')->insert(['id'=>$org,'key'=>Str::random(12),'active'=>true]);
        $membership=DB::table('base_memberships')->insertGetId(['user_id'=>$user->id,'organization_id'=>$org]);
        $roleId=DB::table('base_roles')->insertGetId(['code'=>$role]);
        DB::table('base_membership_roles')->insert(['membership_id'=>$membership,'role_id'=>$roleId]);
        return [$user,$org];
    }

    public function test_invitation_requires_admin_verification_and_is_single_use(): void
    {
        [$member,$otherOrg]=$this->account('member');
        $this->actingAs($member)->withSession(['organization_id'=>$otherOrg]);
        $this->get('/organisation/utilisateurs/inviter')->assertForbidden();
        $this->post('/organisation/utilisateurs/inviter',['channel'=>'email','recipient'=>'invite@example.org'])->assertForbidden();
        [$admin,$org]=$this->account('admin');
        $this->actingAs($admin)->withSession(['organization_id'=>$org]);
        $permission=DB::table('base_permissions')->insertGetId(['code'=>'afree.home.read']);
        DB::table('base_role_permissions')->insert(['role_id'=>DB::table('base_roles')->where('code','admin')->value('id'),'permission_id'=>$permission]);
        $this->followingRedirects()->get('/espace/afree_org')->assertOk()->assertSee('Inviter un utilisateur');
        $this->get('/organisation/utilisateurs/inviter')->assertOk()->assertSee('L’envoi par e-mail et Telegram n’est pas configuré');
        $this->post('/organisation/utilisateurs/inviter',['channel'=>'email','recipient'=>'invite@example.org'])->assertRedirect();
        $delivery=$this->delivery('invite@example.org');
        $path=parse_url($delivery['url'],PHP_URL_PATH);
        $this->assertDatabaseMissing('base_users',['email'=>'invite@example.org']);
        $this->assertDatabaseMissing('base_invitations',['code_hash'=>$delivery['code']]);
        Auth::logout();
        $form=['name'=>'Compte fictif','username'=>'Fictif','password'=>'mot-de-passe-2026','password_confirmation'=>'mot-de-passe-2026'];
        $this->get($path)->assertOk()->assertSee('Vérifier mon invitation');
        $this->post($path,$form)->assertForbidden();
        $bad=$delivery['code']==='123456'?'234567':'123456';
        $this->post($path.'/verifier',['invitation_code'=>$bad])->assertRedirect($path)->assertSessionHasErrors('invitation_code');
        $this->post($path.'/verifier',['invitation_code'=>$delivery['code']])->assertRedirect($path);
        $this->get($path)->assertOk()->assertSee('Créer mon compte');
        $this->post($path,$form)->assertRedirect('/connexion');
        $user=User::where('username','fictif')->firstOrFail();
        $this->assertDatabaseHas('base_memberships',['user_id'=>$user->id,'organization_id'=>$org]);
        $this->get($path)->assertGone();
        $this->post('/connexion',['identifiant'=>'Fictif','password'=>$form['password']])->assertRedirect('/accueil');
        $this->get('/accueil')->assertOk();
    }

    public function test_expired_invitations_and_profiles(): void
    {
        [$user,$org]=$this->account('admin');
        $this->actingAs($user)->withSession(['organization_id'=>$org]);
        $this->post('/organisation/utilisateurs/inviter',['channel'=>'telegram','recipient'=>'+237 600 00 00 00'])->assertRedirect();
        $path=parse_url($this->delivery('+237600000000')['url'],PHP_URL_PATH);
        $this->get('/profil/parametres')->assertOk()->assertDontSee('Mot de passe actuel')->assertSee('Photo de profil');
        $this->get('/profil/adresse-email')->assertOk()->assertSee('Mot de passe actuel');
        $this->get('/profil/photo')->assertNotFound();
        $png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a0XQAAAAASUVORK5CYII=');
        $file=UploadedFile::fake()->createWithContent('profil.png',$png);
        $this->post('/profil/photo',['photo'=>$file])->assertRedirect('/profil/parametres')->assertSessionHasNoErrors();
        $this->get('/profil/photo')->assertOk()->assertHeader('Content-Type','image/png');
        $this->get('/profil/parametres')->assertOk()->assertSee('Votre photo de profil');
        $this->delete('/profil/photo')->assertRedirect('/profil/parametres');
        $this->get('/profil/photo')->assertNotFound();
        Auth::logout();
        $this->travel(25)->hours();
        $this->get($path)->assertGone();
    }


    private function configureTelegram(string $url = 'https://erp.example.org'): void
    {
        config(['invitations.telegram' => [
            'enabled' => true,
            'public_url' => $url,
            'python' => 'test-python',
            'api_id' => '12345',
            'api_hash' => str_repeat('a', 32),
            'account_id' => '67890',
            'session' => '/private/telegram/invitations.session',
        ]]);
    }

    public function test_telegram_invitation_is_sent_only_after_admin_creates_it(): void
    {
        $this->configureTelegram();
        $process = \Illuminate\Support\Facades\Process::fake(['*' => \Illuminate\Support\Facades\Process::result(output: "sent\n")]);
        [$member,$otherOrg]=$this->account('member');
        $page='/organisation/utilisateurs/inviter';
        $this->actingAs($member)->withSession(['organization_id'=>$otherOrg]);
        $this->post($page,['channel'=>'telegram','recipient'=>'+237600000000'])->assertForbidden();
        $process->assertNothingRan();

        [$admin,$org]=$this->account('admin');
        $this->actingAs($admin)->withSession(['organization_id'=>$org]);
        $this->post($page,['channel'=>'telegram','recipient'=>'237600000000'])->assertSessionHasErrors('recipient');
        $process->assertNothingRan();
        $this->post($page,['channel'=>'telegram','recipient'=>'+237 600 00 00 00'])
            ->assertRedirect($page)->assertSessionHas('module_status','Invitation envoyée par Telegram.');
        $this->assertDatabaseHas('base_invitations',['recipient'=>'+237600000000','telegram_delivery_status'=>'sent']);
        $delivery=$this->delivery('+237600000000');
        $process->assertRanTimes(function ($pending) use ($delivery) {
            $payload=json_decode($pending->input, true, flags: JSON_THROW_ON_ERROR);
            return $payload === [
                'phone'=>'+237600000000',
                'link'=>'https://erp.example.org'.parse_url($delivery['url'],PHP_URL_PATH),
                'code'=>$delivery['code'],
            ] && $pending->command === ['test-python',base_path('scripts/telegram_invitation.py'),'send'];
        }, 1);
        $this->get($page)->assertOk()->assertSee('Envoyé');
    }

    public function test_telegram_rejects_local_links_and_does_not_claim_delivery_on_failure(): void
    {
        $page='/organisation/utilisateurs/inviter';
        [$admin,$org]=$this->account('admin');
        $this->actingAs($admin)->withSession(['organization_id'=>$org]);
        $process = \Illuminate\Support\Facades\Process::fake(['*' => \Illuminate\Support\Facades\Process::result(output: "unreachable\n")]);
        $this->configureTelegram('https://127.0.0.1:8000');
        $this->post($page,['channel'=>'telegram','recipient'=>'+237600000000'])->assertRedirect($page);
        $this->assertDatabaseHas('base_invitations',['recipient'=>'+237600000000','telegram_delivery_status'=>'url_invalid']);
        $process->assertNothingRan();

        $this->configureTelegram();
        $this->post($page,['channel'=>'telegram','recipient'=>'+237600000001'])
            ->assertRedirect($page)->assertSessionHas('module_status','Invitation non envoyée : Telegram ne peut pas joindre ce numéro.');
        $this->assertDatabaseHas('base_invitations',['recipient'=>'+237600000001','telegram_delivery_status'=>'unreachable']);
        $this->get($page)->assertOk()->assertSee('Non envoyé : numéro non joignable');

        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
        $this->app->instance('env','local');
        $this->configureTelegram('http://127.0.0.1:8000');
        $this->post('http://127.0.0.1:8001'.$page,['channel'=>'telegram','recipient'=>'+237600000002'])->assertRedirect();
        $this->assertDatabaseHas('base_invitations',['recipient'=>'+237600000002','telegram_delivery_status'=>'unreachable']);
        $process->assertRan(fn ($pending) => str_contains(json_decode($pending->input, true)['link'],'http://127.0.0.1:8001/inscription/'));
    }

    private function delivery(string $recipient): array
    {
        $row=DB::table('base_invitations')->where('recipient',$recipient)->first();
        $payload=json_decode(\Illuminate\Support\Facades\Crypt::decryptString($row->encrypted_preview), true, flags: JSON_THROW_ON_ERROR);
        return ['url'=>route('afree.invitation.show',$payload['token']),'code'=>$payload['code']];
    }

    public function test_invitation_history_preserves_each_code_and_scopes_secrets_to_the_sender(): void
    {
        [$admin,$org]=$this->account('admin');
        $this->actingAs($admin)->withSession(['organization_id'=>$org]);
        $page='/organisation/utilisateurs/inviter';
        $this->post($page,['channel'=>'email','recipient'=>'premier@example.org'])->assertRedirect();
        $this->get($page)->assertSee('premier@example.org');
        $this->get($page)->assertSee('premier@example.org');
        $this->post($page,['channel'=>'telegram','recipient'=>'+237600000001'])->assertRedirect();
        $first=$this->delivery('premier@example.org');
        $second=$this->delivery('+237600000001');

        $this->get($page)->assertOk()->assertSee('premier@example.org')->assertSee('+237600000001')
            ->assertSee($first['url'])->assertSee($first['code'])->assertSee($second['url'])->assertSee($second['code']);

        $other=User::factory()->create();
        $membership=DB::table('base_memberships')->insertGetId(['user_id'=>$other->id,'organization_id'=>$org]);
        DB::table('base_membership_roles')->insert([
            'membership_id'=>$membership,'role_id'=>DB::table('base_roles')->where('code','admin')->value('id'),
        ]);
        $outside=(string)Str::uuid();
        DB::table('base_organizations')->insert(['id'=>$outside,'key'=>'autre-espace','active'=>true]);
        $this->actingAs($other)->get($page)->assertOk()->assertSee('premier@example.org')
            ->assertDontSee($first['url'])->assertDontSee($second['url']);
        $this->withSession(['organization_id'=>$outside])->get($page)->assertForbidden();

        $this->actingAs($admin)->withSession(['organization_id'=>$org]);
        $this->travel(25)->hours();
        $this->get($page)->assertOk()->assertSee('Expirée')->assertSee('premier@example.org')
            ->assertDontSee($first['url'])->assertDontSee($second['url']);
    }

}
