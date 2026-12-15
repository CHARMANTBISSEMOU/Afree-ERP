<?php

declare(strict_types=1);

namespace Tests\Feature;

use Afree\Base\Identity\TelegramOrganizationSettings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Tests\TestCase;

final class TelegramWebConnectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_associates_account_graphically_with_code_and_two_step_password(): void
    {
        $org = (string) Str::uuid();
        $user = User::factory()->create();
        DB::table('base_organizations')->insert(['id'=>$org,'key'=>'test-telegram','active'=>true]);
        $member = DB::table('base_memberships')->insertGetId(['user_id'=>$user->id,'organization_id'=>$org]);
        $admin = DB::table('base_roles')->insertGetId(['code'=>'admin']);
        DB::table('base_membership_roles')->insert(['membership_id'=>$member,'role_id'=>$admin]);
        $store = app(TelegramOrganizationSettings::class);
        $store->update($org, fn () => ['api_id'=>'123','api_hash'=>str_repeat('b',32),'public_url'=>'https://erp.example.org','enabled'=>true]);
        $sequence = Process::sequence()
            ->push('{"status":"code","session":"session-en-cours","code_hash":"hash-confidentiel"}')
            ->push('{"status":"password","session":"session-2fa"}')
            ->push('{"status":"connected","session":"session-connectee","account_id":"1234"}')
            ->push('sent');
        $process = Process::fake(['*'=>$sequence]);
        $page = 'https://localhost/parametres/administration/communications';
        $route = $page.'/telegram/connexion';
        $this->actingAs($user)->withSession(['organization_id'=>$org]);
        $this->post('http://localhost/parametres/administration/communications/telegram/connexion',['step'=>'phone','telegram_phone'=>'+237600000000'])->assertForbidden();
        $this->get($page)->assertSee('Demander le code Telegram');
        $this->post($route,['step'=>'code','telegram_login_code'=>'12345'])->assertRedirect();
        $process->assertNothingRan();
        $this->post($route,['step'=>'phone','telegram_phone'=>'+237600000000'])->assertRedirect();
        $this->get($page)->assertSee('Vérifier le code')->assertDontSee('session-en-cours')->assertDontSee('hash-confidentiel');
        $this->post($route,['step'=>'code','telegram_login_code'=>'12345'])->assertRedirect();
        $this->get($page)->assertSee('Associer le compte');
        $this->post($route,['step'=>'password','telegram_2fa_password'=>'mot-de-passe-fictif'])->assertRedirect()->assertSessionMissing('afree.telegram_connection');
        $this->assertSame('1234',$store->read($org)['account_id']);
        $this->assertSame('session-connectee',$store->read($org)['auth_session']);
        $this->assertStringNotContainsString('session-connectee',DB::table('base_delivery_settings')->where('organization_id',$org)->value('encrypted_config'));
        $this->get($page)->assertSee('Compte expéditeur associé')->assertDontSee('session-connectee');
        $this->post('https://localhost/organisation/utilisateurs/inviter',['channel'=>'telegram','recipient'=>'+237600000001'])
            ->assertSessionHas('module_status','Invitation envoyée par Telegram.');
        $process->assertRan(fn ($pending) => (json_decode($pending->input,true)['session']??null) === 'session-connectee');
    }
}
