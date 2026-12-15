<?php
declare(strict_types=1);
namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class AdminSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_config_and_roles_are_scoped_and_secrets_not_rendered(): void
    {
        $org=(string)Str::uuid();
        $outside=(string)Str::uuid();
        DB::table('base_organizations')->insert([['id'=>$org,'key'=>'papeterie'],['id'=>$outside,'key'=>'autre']]);
        $admin=User::factory()->create(['name'=>'Admin de test']);
        $member=User::factory()->create(['name'=>'Membre de test']);
        $other=User::factory()->create(['name'=>'Compte hors périmètre']);
        $a=DB::table('base_memberships')->insertGetId(['user_id'=>$admin->id,'organization_id'=>$org]);
        $m=DB::table('base_memberships')->insertGetId(['user_id'=>$member->id,'organization_id'=>$org]);
        $o=DB::table('base_memberships')->insertGetId(['user_id'=>$other->id,'organization_id'=>$outside]);
        $adminRole=DB::table('base_roles')->insertGetId(['code'=>'admin']);
        $memberRole=DB::table('base_roles')->insertGetId(['code'=>'member']);
        DB::table('base_membership_roles')->insert([['membership_id'=>$a,'role_id'=>$adminRole],['membership_id'=>$m,'role_id'=>$memberRole]]);
        $channels='/parametres/administration/communications';
        $roles='/parametres/administration/roles';
        $this->actingAs($member)->withSession(['organization_id'=>$org]);
        $this->get($channels)->assertForbidden();
        $this->post($channels,['smtp_tls'=>'tls'])->assertForbidden();
        $this->get($roles)->assertForbidden();
        $this->post("$roles/$m",['role'=>'admin'])->assertForbidden();
        $this->actingAs($admin)->withSession(['organization_id'=>$org]);
        $this->get('/profil/parametres')->assertOk()->assertSee('E-mail et Telegram')->assertSee('Rôles des utilisateurs');
        $smtpSecret='mot-smtp-fictif';
        $telegramSecret='123456:'.str_repeat('a',32);
        $this->from($channels)->post($channels,['smtp_tls'=>'starttls','telegram_token'=>'jeton-invalide','smtp_password'=>$smtpSecret])
            ->assertSessionHasErrors('telegram_token')->assertSessionMissing('_old_input.smtp_password')->assertSessionMissing('_old_input.telegram_token');
        $this->post($channels,['smtp_tls'=>'starttls','smtp_host'=>'smtp.example.org','smtp_port'=>587,'smtp_password'=>$smtpSecret,'telegram_token'=>$telegramSecret])
            ->assertRedirect($channels)->assertSessionHasNoErrors();
        $encrypted=DB::table('base_delivery_settings')->where('organization_id',$org)->value('encrypted_config');
        $this->assertStringNotContainsString($smtpSecret,$encrypted);
        $decoded=json_decode(Crypt::decryptString($encrypted),true);
        $this->assertSame($telegramSecret,$decoded['telegram_token']);
        $this->get($channels)->assertOk()->assertSee('smtp.example.org')->assertDontSee($smtpSecret)->assertDontSee($telegramSecret);
        $telegramPath="$channels/telegram";
        $hash=str_repeat('b',32);
        $this->from($channels)->post($telegramPath,['telegram_api_id'=>123,'telegram_api_hash'=>$hash,'telegram_public_url'=>'https://127.0.0.1'])
            ->assertSessionHasErrors('telegram_public_url')->assertSessionMissing('_old_input.telegram_api_hash');
        $this->post($telegramPath,['telegram_api_id'=>123,'telegram_api_hash'=>$hash,'telegram_public_url'=>'https://erp.example.org','telegram_active'=>'1'])
            ->assertRedirect($channels)->assertSessionHasNoErrors();
        $saved=app(\Afree\Base\Identity\TelegramOrganizationSettings::class);
        $this->assertTrue($saved->enabled($org));
        $this->assertNull($saved->read($outside));
        $this->get($channels)->assertOk()->assertSee('https://erp.example.org')->assertDontSee($hash)->assertDontSee('Jeton du bot Telegram');
        $this->assertSame($hash,$saved->read($org)['api_hash']);
        $this->post($telegramPath,['telegram_api_id'=>123,'telegram_public_url'=>'https://erp.example.org'])->assertSessionHasNoErrors();
        $this->assertFalse($saved->enabled($org));
        $this->post($telegramPath,['telegram_api_id'=>123])->assertSessionHasNoErrors();
        $this->assertSame('', $saved->read($org)['public_url']);
        $this->travel(61)->seconds();
        $this->from($channels)->post($telegramPath,['telegram_api_id'=>123,'telegram_active'=>'1'])
            ->assertSessionHasErrors('telegram_public_url');
        $this->from($channels)->post($telegramPath,['telegram_api_id'=>123,'telegram_active'=>'1','telegram_public_url'=>'http://127.0.0.1:8000'])
            ->assertSessionHasErrors('telegram_public_url');
        $this->assertSame($hash,$saved->read($org)['api_hash']);
        $this->assertSame($telegramSecret,json_decode(Crypt::decryptString(DB::table('base_delivery_settings')->where('organization_id',$org)->value('encrypted_config')),true)['telegram_token']);
        $this->actingAs($member)->post($telegramPath,['telegram_api_id'=>123])->assertForbidden();
        $this->actingAs($admin);
        $this->get($roles)->assertOk()->assertSee('Membre de test')->assertDontSee('Compte hors périmètre');
        $this->post("$roles/$o",['role'=>'admin'])->assertNotFound();
        $this->post("$roles/$a",['role'=>'member'])->assertForbidden();
        $this->post("$roles/$m",['role'=>'admin'])->assertRedirect($roles);
        $this->assertDatabaseHas('base_membership_roles',['membership_id'=>$m,'role_id'=>$adminRole]);
        $this->assertDatabaseMissing('base_membership_roles',['membership_id'=>$m,'role_id'=>$memberRole]);
    }
}
