<?php

declare(strict_types=1);

namespace Afree\Crm\Tests\Feature;

use Afree\Crm\Application\Followups\DispatchDueFollowups;
use Afree\Crm\Security\CrmGate;
use Afree\Crm\Tests\Support\CrmTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

final class EmailSettingsTest extends TestCase
{
    use CrmTestHelpers;
    use RefreshDatabase;

    private const URL = '/espace/afree_crm/parametres/email';

    public function test_permission_is_required_even_when_the_code_is_not_registered(): void
    {
        $org = $this->organization();
        $this->actAs($this->memberWith($org, ['crm.lead.read']), $org);
        DB::table('base_permissions')->where('code', CrmGate::EMAIL_SETTINGS_MANAGE)->delete();

        $this->get('/espace/afree_crm/prospects')->assertOk()
            ->assertSee('/espace/afree_crm/prospects', false)->assertDontSee(self::URL, false);
        $this->get(self::URL)->assertForbidden();
        $this->put(self::URL, $this->payload('a'))->assertForbidden();
        $this->assertDatabaseCount('crm_email_settings', 0);
    }

    public function test_profile_must_belong_to_the_organization_and_save_never_sends(): void
    {
        $a = $this->organization();
        $b = $this->organization();
        $this->configureProfiles($a, $b);
        $admin = $this->memberWith($a, [CrmGate::EMAIL_SETTINGS_MANAGE]);
        $this->actAs($admin, $a);
        $this->get(self::URL)->assertOk()->assertSee('Envoi non configuré')
            ->assertSee('Profil A')->assertDontSee('Profil B')->assertSee(self::URL, false);

        $this->put(self::URL, $this->payload('b'))->assertSessionHasErrors(['profile', 'from_email']);
        $this->put(self::URL, array_replace($this->payload('a'), ['reply_to' => 'adresse-invalide']))
            ->assertSessionHasErrors('reply_to');
        $this->assertDatabaseCount('crm_email_settings', 0);

        Mail::shouldReceive('mailer')->never();
        $mailers = config('mail.mailers');
        $this->put(self::URL, $this->payload('a') + ['organization_id' => $b])
            ->assertRedirect(self::URL)->assertSessionHasNoErrors();
        $this->put(self::URL, array_replace($this->payload('a'), ['reply_to' => 'autre@example.test']))
            ->assertRedirect(self::URL)->assertSessionHasNoErrors();

        $this->assertSame($mailers, config('mail.mailers'));
        $this->assertDatabaseHas('crm_email_settings', [
            'organization_id' => $a, 'from_email' => 'a@example.test', 'reply_to' => 'autre@example.test',
        ]);
        $this->assertDatabaseMissing('crm_email_settings', ['organization_id' => $b]);
        $this->get(self::URL)->assertOk()->assertSee('Configuration validée')->assertSee('autre@example.test');
        $this->withSession(['organization_id' => $b])->get(self::URL)->assertForbidden();
    }

    public function test_permission_sync_assigns_the_dedicated_permission_to_admin(): void
    {
        $admin = DB::table('base_roles')->where('code', 'admin')->value('id')
            ?? DB::table('base_roles')->insertGetId(['code' => 'admin']);
        $this->artisan('crm:permissions')->assertSuccessful();

        $id = DB::table('base_permissions')->where('code', CrmGate::EMAIL_SETTINGS_MANAGE)->value('id');
        $this->assertNotNull($id);
        $this->assertDatabaseHas('base_role_permissions', ['role_id' => $admin, 'permission_id' => $id]);
    }

    public function test_smtp_profile_requires_enforced_tls_and_peer_verification(): void
    {
        $org = $this->organization();
        $this->actAs($this->memberWith($org, [CrmGate::EMAIL_SETTINGS_MANAGE]), $org);
        config([
            'crm.email_profiles' => [
                'a' => ['label' => 'Relais approuvé', 'mailer' => 'relay', 'senders' => [$org => ['a@example.test']]],
            ],
            'mail.mailers.relay' => [
                'transport' => 'smtp', 'scheme' => 'smtp', 'host' => 'relay.example.test', 'port' => 587,
            ],
        ]);

        $this->put(self::URL, $this->payload('a'))->assertSessionHasErrors('profile');
        config(['mail.mailers.relay.require_tls' => true]);
        Mail::shouldReceive('mailer')->never();
        $this->put(self::URL, $this->payload('a'))->assertSessionHasNoErrors();
        config(['mail.mailers.relay.verify_peer' => false]);
        $this->get(self::URL)->assertOk()->assertSee('Configuration à revoir');
    }

    public function test_worker_selects_each_transport_by_the_followup_organization_and_fails_closed(): void
    {
        $a = $this->organization();
        $b = $this->organization();
        $unconfigured = $this->organization();
        $this->configureProfiles($a, $b);
        foreach ([$a => 'a', $b => 'b'] as $org => $profile) {
            $this->actAs($this->memberWith($org, [CrmGate::EMAIL_SETTINGS_MANAGE]), $org);
            $this->put(self::URL, $this->payload($profile))->assertSessionHasNoErrors();
            $this->dueFollowup($org);
        }
        $this->dueFollowup($unconfigured);
        $default = Mail::mailer('array')->getSymfonyTransport();

        $this->assertSame(['sent' => 2, 'failed' => 1, 'skipped' => 0], app(DispatchDueFollowups::class)->handle());
        $this->assertCount(0, $default->messages());
        foreach (['a', 'b'] as $profile) {
            $messages = Mail::mailer('memory_'.$profile)->getSymfonyTransport()->messages();
            $this->assertCount(1, $messages);
            $email = $messages->first()->getOriginalMessage();
            $this->assertSame($profile.'@example.test', $email->getFrom()[0]->getAddress());
            $this->assertSame('reply-'.$profile.'@example.test', $email->getReplyTo()[0]->getAddress());
        }
        $this->assertDatabaseHas('crm_scheduled_followups', [
            'organization_id' => $unconfigured, 'status' => 'failed',
        ]);
    }

    private function configureProfiles(string $a, string $b): void
    {
        config([
            'mail.default' => 'array',
            'mail.mailers.memory_a' => ['transport' => 'array'],
            'mail.mailers.memory_b' => ['transport' => 'array'],
            'crm.email_profiles' => [
                'a' => ['label' => 'Profil A', 'mailer' => 'memory_a', 'senders' => [$a => ['a@example.test']]],
                'b' => ['label' => 'Profil B', 'mailer' => 'memory_b', 'senders' => [$b => ['b@example.test']]],
            ],
        ]);
    }

    private function payload(string $profile): array
    {
        return ['profile' => $profile, 'from_email' => $profile.'@example.test', 'reply_to' => 'reply-'.$profile.'@example.test'];
    }

    private function dueFollowup(string $organization): void
    {
        $lead = (string) Str::uuid();
        DB::table('crm_leads')->insert([
            'id' => $lead, 'organization_id' => $organization, 'name' => 'Prospect de recette',
            'status' => 'new', 'email' => 'prospect@example.test',
        ]);
        DB::table('crm_scheduled_followups')->insert([
            'id' => (string) Str::uuid(), 'organization_id' => $organization, 'lead_id' => $lead,
            'created_by' => $this->app['auth']->id(), 'recipient_email' => 'prospect@example.test',
            'subject' => 'Relance de recette', 'body' => 'Message fictif',
            'scheduled_at' => now('UTC')->subMinute(), 'status' => 'scheduled', 'send_key' => (string) Str::uuid(),
        ]);
    }
}
