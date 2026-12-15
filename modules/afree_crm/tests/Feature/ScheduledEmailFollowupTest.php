<?php

declare(strict_types=1);

namespace Afree\Crm\Tests\Feature;

use Afree\Crm\Tests\Support\CrmTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

/**
 * Couvre tous les critères d'acceptation de la fiche Groupe 7 (section 4 & 8) :
 * - rien avant l'heure, 1 seul envoi à l'échéance via le transport de test du socle ;
 * - aucun double envoi au rejeu de la commande planifiée ;
 * - annulation avant échéance garantissant l'absence d'envoi ;
 * - changement d'adresse e-mail bloqué avant émission ;
 * - échec du transport tracé sans casser le lot ;
 * - permissions distinctes (un lecteur ne peut ni programmer ni annuler) et isolation inter-organisations.
 */
final class ScheduledEmailFollowupTest extends TestCase
{
    use CrmTestHelpers;
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_followup_is_not_sent_before_due_time_sent_once_at_due_time_and_never_duplicated(): void
    {
        $this->withoutVite();
        Carbon::setTestNow(Carbon::parse('2026-12-14 10:00:00', 'UTC'));

        $org = $this->organization();
        $user = $this->memberWith($org, ['crm.lead.read', 'crm.followup.read', 'crm.followup.schedule']);
        $this->configureTransport($org);
        $leadId = $this->createLead($org, 'ecole@example.test');

        $this->actingAs($user)->withSession(['organization_id' => $org]);

        $this->post("/espace/afree_crm/prospects/{$leadId}/relances", [
            'scheduled_at' => '2026-12-14 12:00:00',
            'timezone' => 'UTC',
            'subject' => 'Relance 100 cahiers',
            'body' => 'Bonjour, revenons vers vous pour votre demande de 100 cahiers.',
            'confirmed' => '1',
            'send_key' => (string) Str::uuid(),
        ])->assertRedirect('/espace/afree_crm/relances');

        $mailer = Mail::mailer('array')->getSymfonyTransport();
        $mailer->flush();

        // 1. Avant l'échéance (11:59 UTC) : rien ne part.
        Carbon::setTestNow(Carbon::parse('2026-12-14 11:59:00', 'UTC'));
        Artisan::call('crm:dispatch-followups');
        $this->assertCount(0, $mailer->messages());
        $this->assertDatabaseHas('crm_scheduled_followups', [
            'organization_id' => $org,
            'lead_id' => $leadId,
            'status' => 'scheduled',
            'attempts' => 0,
        ]);

        // 2. À l'échéance (12:00 UTC) : exactement 1 envoi dans la boîte de test du socle.
        Carbon::setTestNow(Carbon::parse('2026-12-14 12:00:00', 'UTC'));
        Artisan::call('crm:dispatch-followups');
        $this->assertCount(1, $mailer->messages());

        $row = DB::table('crm_scheduled_followups')->where('lead_id', $leadId)->first();
        $this->assertNotNull($row);
        $this->assertSame('sent', $row->status);
        $this->assertSame(1, (int) $row->attempts);
        $this->assertNotNull($row->sent_at);
        $this->assertNotNull($row->transport_reference);

        // 3. Rejeu de la commande : aucun deuxième envoi.
        Artisan::call('crm:dispatch-followups');
        $this->assertCount(1, $mailer->messages());
    }

    public function test_web_followup_uses_selected_timezone_and_displays_it_without_rescheduling(): void
    {
        $this->withoutVite();
        Carbon::setTestNow(Carbon::parse('2026-12-14 10:00:00', 'UTC'));
        $org = $this->organization();
        $user = $this->memberWith($org, ['crm.lead.read', 'crm.followup.read', 'crm.followup.schedule']);
        $leadId = $this->createLead($org, 'horaire@example.test');
        $this->actingAs($user)->withSession(['organization_id' => $org]);
        $this->get("/espace/afree_crm/prospects/{$leadId}/relances/nouvelle")
            ->assertOk()->assertSee('name="timezone"', false)->assertSee('Africa/Douala');
        $this->post("/espace/afree_crm/prospects/{$leadId}/relances", [
            'scheduled_at' => '2026-12-14T14:30',
            'timezone' => 'Africa/Douala',
            'subject' => 'Relance à Douala',
            'body' => 'Message de test.',
            'confirmed' => '1',
            'send_key' => (string) Str::uuid(),
        ])->assertRedirect('/espace/afree_crm/relances');
        $this->assertDatabaseHas('crm_scheduled_followups', ['lead_id' => $leadId, 'scheduled_at' => '2026-12-14 13:30:00']);
        $this->get('/espace/afree_crm/relances?fuseau=Africa%2FDouala&format=12')
            ->assertOk()->assertSee('Échéance (Africa/Douala)')->assertSee('14/12/2026 02:30 PM +01:00');
        $this->assertDatabaseHas('crm_scheduled_followups', ['lead_id' => $leadId, 'scheduled_at' => '2026-12-14 13:30:00']);
    }

    public function test_cancelled_followup_is_never_sent_at_due_time(): void
    {
        $this->withoutVite();
        Carbon::setTestNow(Carbon::parse('2026-12-14 10:00:00', 'UTC'));

        $org = $this->organization();
        $user = $this->memberWith($org, ['crm.followup.read', 'crm.followup.schedule', 'crm.followup.cancel']);
        $this->configureTransport($org);
        $leadId = $this->createLead($org, 'annule@example.test');

        $this->actingAs($user)->withSession(['organization_id' => $org]);
        $response = $this->postJson("/api/v1/crm/leads/{$leadId}/followups", [
            'scheduled_at' => '2026-12-14 14:00:00',
            'timezone' => 'UTC',
            'subject' => 'Relance à annuler',
            'body' => 'Ce message ne doit jamais partir.',
            'confirmed' => true,
            'send_key' => (string) Str::uuid(),
        ])->assertCreated();

        $followupId = (string) $response->json('data.id');

        $this->postJson("/api/v1/crm/followups/{$followupId}/cancel")
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        $mailer = Mail::mailer('array')->getSymfonyTransport();
        $mailer->flush();

        Carbon::setTestNow(Carbon::parse('2026-12-14 15:00:00', 'UTC'));
        Artisan::call('crm:dispatch-followups');

        $this->assertCount(0, $mailer->messages());
        $this->assertDatabaseHas('crm_scheduled_followups', [
            'id' => $followupId,
            'status' => 'cancelled',
            'attempts' => 0,
        ]);
    }

    public function test_changed_lead_email_blocks_sending_and_marks_followup_failed(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-14 10:00:00', 'UTC'));

        $org = $this->organization();
        $user = $this->memberWith($org, ['crm.followup.schedule']);
        $this->configureTransport($org);
        $leadId = $this->createLead($org, 'ancien@example.test');

        $this->actingAs($user)->withSession(['organization_id' => $org]);
        $response = $this->postJson("/api/v1/crm/leads/{$leadId}/followups", [
            'scheduled_at' => '2026-12-14 11:00:00',
            'timezone' => 'UTC',
            'subject' => 'Relance',
            'body' => 'Message',
            'confirmed' => true,
            'send_key' => (string) Str::uuid(),
        ])->assertCreated();

        $followupId = (string) $response->json('data.id');

        // L'adresse du prospect change avant l'échéance.
        DB::table('crm_leads')->where('id', $leadId)->update(['email' => 'nouveau@example.test']);

        $mailer = Mail::mailer('array')->getSymfonyTransport();
        $mailer->flush();

        Carbon::setTestNow(Carbon::parse('2026-12-14 11:05:00', 'UTC'));
        Artisan::call('crm:dispatch-followups');

        $this->assertCount(0, $mailer->messages());
        $row = DB::table('crm_scheduled_followups')->where('id', $followupId)->first();
        $this->assertSame('failed', $row->status);
        $this->assertStringContainsString('changé', (string) $row->last_error);
    }

    public function test_transport_failure_is_recorded_as_failed(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-14 10:00:00', 'UTC'));

        $org = $this->organization();
        $user = $this->memberWith($org, ['crm.followup.schedule']);
        $this->configureTransport($org);
        $leadId = $this->createLead($org, 'echec@example.test');

        $this->actingAs($user)->withSession(['organization_id' => $org]);
        $response = $this->postJson("/api/v1/crm/leads/{$leadId}/followups", [
            'scheduled_at' => '2026-12-14 10:30:00',
            'timezone' => 'UTC',
            'subject' => 'Relance test erreur',
            'body' => 'Contenu confidentiel',
            'confirmed' => true,
            'send_key' => (string) Str::uuid(),
        ])->assertCreated();

        $followupId = (string) $response->json('data.id');

        $transport = Mail::mailer('array');
        Mail::shouldReceive('mailer')->with('array')->once()
            ->andThrow(new RuntimeException('Détail privé du fournisseur'));
        $this->assertCount(0, $transport->getSymfonyTransport()->messages());

        Carbon::setTestNow(Carbon::parse('2026-12-14 10:35:00', 'UTC'));
        Artisan::call('crm:dispatch-followups');

        $row = DB::table('crm_scheduled_followups')->where('id', $followupId)->first();
        $this->assertSame('failed', $row->status);
        $this->assertSame('Échec du transport e-mail. Vérifiez le profil de l’organisation.', $row->last_error);
        $this->assertStringNotContainsString('Contenu confidentiel', (string) $row->last_error);
    }

    public function test_permissions_and_organization_isolation_are_enforced(): void
    {
        $this->withoutVite();
        $orgA = $this->organization();
        $orgB = $this->organization();

        $leadA = $this->createLead($orgA, 'client-a@example.test');
        $leadB = $this->createLead($orgB, 'client-b@example.test');

        // Un lecteur seul ne peut ni programmer ni annuler.
        $readerA = $this->memberWith($orgA, ['crm.lead.read', 'crm.followup.read']);
        $this->actingAs($readerA)->withSession(['organization_id' => $orgA]);
        $this->get('/espace/afree_crm/relances')->assertOk();
        $this->get("/espace/afree_crm/prospects/{$leadA}/relances/nouvelle")->assertForbidden();
        $this->postJson("/api/v1/crm/leads/{$leadA}/followups", [
            'scheduled_at' => '2026-12-15 10:00:00',
            'subject' => 'Interdit',
            'body' => 'Interdit',
            'confirmed' => true,
            'send_key' => (string) Str::uuid(),
        ])->assertForbidden();

        // Un utilisateur habilité de A ne peut pas programmer sur un prospect de B.
        $schedulerA = $this->memberWith($orgA, ['crm.followup.read', 'crm.followup.schedule', 'crm.followup.cancel']);
        $this->actingAs($schedulerA)->withSession(['organization_id' => $orgA]);
        $this->get("/espace/afree_crm/prospects/{$leadB}/relances/nouvelle")->assertNotFound();
        $this->postJson("/api/v1/crm/leads/{$leadB}/followups", [
            'scheduled_at' => '2026-12-15 10:00:00',
            'subject' => 'Inter-org',
            'body' => 'Inter-org',
            'confirmed' => true,
            'send_key' => (string) Str::uuid(),
        ])->assertNotFound();

        // Une relance créée dans A ne peut pas être annulée par B.
        $created = $this->postJson("/api/v1/crm/leads/{$leadA}/followups", [
            'scheduled_at' => '2026-12-15 10:00:00',
            'subject' => 'Relance A',
            'body' => 'Texte A',
            'confirmed' => true,
            'send_key' => (string) Str::uuid(),
        ])->assertCreated();
        $followupA = (string) $created->json('data.id');

        $schedulerB = $this->memberWith($orgB, ['crm.followup.read', 'crm.followup.cancel']);
        $this->actingAs($schedulerB)->withSession(['organization_id' => $orgB]);
        $this->postJson("/api/v1/crm/followups/{$followupA}/cancel")->assertNotFound();
        $this->getJson('/api/v1/crm/followups')->assertOk()->assertJsonCount(0, 'data');
    }


    public function test_web_double_click_and_api_replay_create_one_followup_and_conflicting_payload_is_rejected(): void
    {
        $this->withoutVite();
        $org = $this->organization();
        $lead = $this->createLead($org, 'ecole@example.test');
        $user = $this->memberWith($org, ['crm.lead.read', 'crm.followup.read', 'crm.followup.schedule']);
        $this->actingAs($user)->withSession(['organization_id' => $org]);

        $web = "/espace/afree_crm/prospects/{$lead}/relances";
        $form = $this->get("$web/nouvelle")->assertOk();
        $form->assertViewHas('sendKey');
        $key = $form->viewData('sendKey');
        $form->assertSee('name="send_key" value="'.$key.'"', false);
        $api = "/api/v1/crm/leads/{$lead}/followups";
        $payload = [
            'scheduled_at' => '2026-12-14 12:00:00', 'timezone' => 'UTC',
            'subject' => 'Relance', 'body' => 'Message', 'confirmed' => '1', 'send_key' => $key,
        ];

        $this->post($web, $payload)->assertRedirect('/espace/afree_crm/relances');
        $id = DB::table('crm_scheduled_followups')->where('lead_id', $lead)->value('id');
        $this->post($web, $payload)->assertRedirect('/espace/afree_crm/relances')
            ->assertSessionHas('module_status', 'Relance e-mail déjà enregistrée.');
        $this->postJson($api, $payload)->assertOk()->assertJsonPath('data.id', $id);
        $this->postJson($api, array_replace($payload, ['body' => 'Autre message']))
            ->assertConflict()->assertJsonPath('code', 'crm.followup.key_conflict');
        $this->assertSame(1, DB::table('crm_scheduled_followups')->where('lead_id', $lead)->count());
        $this->assertSame('Message', DB::table('crm_scheduled_followups')->where('id', $id)->value('body'));
    }

    public function test_opposition_cancels_pending_followups_and_blocks_form_and_api(): void
    {
        $this->withoutVite();
        $org = $this->organization();
        $lead = $this->createLead($org, 'ecole@example.test');
        $user = $this->memberWith($org, ['crm.lead.read', 'crm.lead.update', 'crm.followup.schedule']);
        $this->actingAs($user)->withSession(['organization_id' => $org]);
        $this->configureTransport($org);
        $web = "/espace/afree_crm/prospects/{$lead}";
        $api = "/api/v1/crm/leads/{$lead}/followups";
        $payload = [
            'scheduled_at' => '2026-12-14 12:00:00', 'timezone' => 'UTC',
            'subject' => 'Relance', 'body' => 'Message', 'confirmed' => '1', 'send_key' => (string) Str::uuid(),
        ];
        $id = $this->postJson($api, $payload)->assertCreated()->json('data.id');
        $this->patch("$web/opposition-email", ['email_followup_opted_out' => '1'])->assertRedirect($web);
        $this->assertDatabaseHas('crm_scheduled_followups', ['id' => $id, 'status' => 'cancelled']);
        $this->get("$web/relances/nouvelle")->assertOk()->assertSee('s’oppose')->assertDontSee('name="send_key"', false);
        $this->postJson($api, array_replace($payload, ['send_key' => (string) Str::uuid()]))
            ->assertUnprocessable()->assertJsonPath('code', 'crm.followup.invalid');

        Carbon::setTestNow(Carbon::parse('2026-12-14 12:00:00', 'UTC'));
        Artisan::call('crm:dispatch-followups');
        $this->assertCount(0, Mail::mailer('array')->getSymfonyTransport()->messages());
    }

    public function test_dispatch_rechecks_opposition_even_if_followup_is_still_scheduled(): void
    {
        $org = $this->organization();
        $lead = $this->createLead($org, 'ecole@example.test');
        $user = $this->memberWith($org, ['crm.followup.schedule']);
        $this->actingAs($user)->withSession(['organization_id' => $org]);
        $this->configureTransport($org);
        $id = $this->postJson("/api/v1/crm/leads/{$lead}/followups", [
            'scheduled_at' => '2026-12-14 12:00:00', 'timezone' => 'UTC',
            'subject' => 'Relance', 'body' => 'Message', 'confirmed' => '1', 'send_key' => (string) Str::uuid(),
        ])->assertCreated()->json('data.id');
        DB::table('crm_leads')->where('id', $lead)->update(['email_followup_opted_out' => true]);

        Carbon::setTestNow(Carbon::parse('2026-12-14 12:00:00', 'UTC'));
        Artisan::call('crm:dispatch-followups');
        $this->assertDatabaseHas('crm_scheduled_followups', [
            'id' => $id, 'status' => 'failed', 'last_error' => 'Le prospect s’oppose aux relances e-mail.',
        ]);
        $this->assertCount(0, Mail::mailer('array')->getSymfonyTransport()->messages());
    }

    private function configureTransport(string $organization): void
    {
        $sender = 'crm@example.test';
        config(['crm.email_profiles' => [
            'test' => ['label' => 'Test', 'mailer' => 'array', 'senders' => [$organization => [$sender]]],
        ]]);
        DB::table('crm_email_settings')->insert([
            'organization_id' => $organization, 'profile' => 'test', 'from_email' => $sender,
        ]);
    }

    private function createLead(string $organizationId, ?string $email): string
    {
        $id = (string) Str::uuid();
        DB::table('crm_leads')->insert([
            'id' => $id,
            'organization_id' => $organizationId,
            'name' => 'École Les Palmiers',
            'email' => $email,
            'status' => 'new',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }
}
