<?php

declare(strict_types=1);

namespace Afree\Crm\Tests\Feature;

use Afree\Crm\Tests\Support\CrmTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class OpportunityTest extends TestCase
{
    use CrmTestHelpers;
    use RefreshDatabase;

    private const ALL = ['crm.opportunity.read', 'crm.opportunity.create', 'crm.opportunity.update', 'crm.activity.manage', 'crm.lead.read'];

    private string $organizationId;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('t', 32))]);
        $this->app->setLocale('fr');
        $this->organizationId = $this->organization();
    }

    public function test_opportunity_can_be_created_followed_and_closed(): void
    {
        $user = $this->memberWith($this->organizationId, self::ALL);
        $this->actAs($user, $this->organizationId);
        $lead = $this->lead($this->organizationId);

        $this->get('/espace/afree_crm/opportunites/nouvelle')->assertOk()->assertSee('École Les Acacias');
        $this->post('/espace/afree_crm/opportunites', $this->payload($lead))->assertRedirect();
        $id = DB::table('crm_opportunities')->sole()->id;
        $url = '/espace/afree_crm/opportunites/'.$id;

        $this->post($url.'/activites', ['type' => 'call', 'content' => 'Premier appel', 'occurred_at' => now()->format('Y-m-d\TH:i')])
            ->assertRedirect();
        $this->get($url)->assertOk()->assertSee('Premier appel')->assertSee('Appel');
        $this->get($url.'/modifier')->assertOk();
        $this->get('/espace/afree_crm/prospects/'.$lead)->assertOk()->assertSee('opportunites?prospect='.$lead, false);

        $this->patch($url, $this->payload($lead, ['result' => 'won']))->assertRedirect();
        $this->assertNotNull(DB::table('crm_opportunities')->sole()->closed_at);
        $this->get('/espace/afree_crm/opportunites?etat=won')->assertOk()->assertSee('Fourniture de cahiers');
        $this->get('/espace/afree_crm/opportunites?etat=lost')->assertOk()->assertDontSee('Fourniture de cahiers');
    }

    public function test_another_organization_cannot_reach_the_data(): void
    {
        $owner = $this->memberWith($this->organizationId, self::ALL);
        $lead = $this->lead($this->organizationId);
        $this->actAs($owner, $this->organizationId)->post('/espace/afree_crm/opportunites', $this->payload($lead));
        $url = '/espace/afree_crm/opportunites/'.DB::table('crm_opportunities')->sole()->id;

        $other = $this->organization();
        $intruder = $this->memberWith($other, self::ALL);
        $this->actAs($intruder, $other);

        $this->get('/espace/afree_crm/opportunites')->assertOk()->assertDontSee('Fourniture de cahiers');
        $this->get($url)->assertNotFound();
        $this->patch($url, $this->payload($lead))->assertNotFound();
        $this->post($url.'/activites', ['type' => 'note', 'content' => 'x', 'occurred_at' => now()->format('Y-m-d\TH:i')])->assertNotFound();
        $this->postJson('/espace/afree_crm/opportunites', $this->payload($lead))->assertJsonValidationErrors(['lead_id']);
    }

    public function test_permissions_are_required(): void
    {
        $lead = $this->lead($this->organizationId);
        $reader = $this->memberWith($this->organizationId, ['crm.opportunity.read']);
        $this->actAs($reader, $this->organizationId);

        $this->get('/espace/afree_crm/opportunites')->assertOk();
        $this->get('/espace/afree_crm/opportunites/nouvelle')->assertForbidden();
        $this->post('/espace/afree_crm/opportunites', $this->payload($lead))->assertForbidden();
    }

    public function test_migrations_can_be_rolled_back_and_reapplied(): void
    {
        foreach (['000200_create_crm_opportunities' => 'crm_opportunities', '000300_create_crm_activities' => 'crm_activities'] as $file => $table) {
            $migration = require dirname(__DIR__, 2).'/migrations/2026_12_14_'.$file.'_table.php';
            $migration->down();
            $this->assertFalse(\Illuminate\Support\Facades\Schema::hasTable($table));
            $migration->up();
            $this->assertTrue(\Illuminate\Support\Facades\Schema::hasTable($table));
        }
    }

    private function lead(string $organizationId): string
    {
        $id = (string) Str::uuid();
        DB::table('crm_leads')->insert(['id' => $id, 'organization_id' => $organizationId, 'name' => 'École Les Acacias', 'status' => 'qualified']);

        return $id;
    }

    /** @return array<string, mixed> */
    private function payload(string $lead, array $overrides = []): array
    {
        return array_replace(['lead_id' => $lead, 'title' => 'Fourniture de cahiers', 'stage' => 'proposal', 'next_action' => 'Rappeler', 'next_action_on' => '2026-12-20'], $overrides);
    }
}
