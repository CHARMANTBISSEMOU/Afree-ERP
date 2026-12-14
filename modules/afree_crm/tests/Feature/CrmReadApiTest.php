<?php

declare(strict_types=1);

namespace Afree\Crm\Tests\Feature;

use Afree\Crm\Contracts\Events\LeadCreated;
use Afree\Crm\Contracts\Events\OpportunityLost;
use Afree\Crm\Contracts\Events\OpportunityWon;
use Afree\Crm\Tests\Support\ConversionFixtures;
use Afree\Crm\Tests\Support\CrmTestHelpers;
use Afree\Crm\Tests\Support\OpportunityFixtures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\TestCase;

final class CrmReadApiTest extends TestCase
{
    use ConversionFixtures;
    use CrmTestHelpers;
    use OpportunityFixtures;
    use RefreshDatabase;

    private const CONTACT_FIELDS = ['email', 'phone', 'whatsappPhone', 'whatsapp_phone', 'contactName', 'contact_name', 'need'];

    private string $organizationId;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('t', 32))]);
        $this->app->setLocale('fr');
        $this->organizationId = $this->organization();
    }

    public function test_leads_are_listed_filtered_and_paginated_without_contact_data(): void
    {
        $this->insertLead($this->organizationId, ['status' => 'new', 'created_at' => now()->subDay()]);
        $qualified = $this->insertLead($this->organizationId, ['name' => 'Lycée Bilingue', 'status' => 'qualified']);
        $this->insertLead($this->organization());
        $this->actAs($this->memberWith($this->organizationId, ['crm.lead.read']), $this->organizationId);

        $all = $this->getJson('/api/v1/crm/leads?per_page=1')->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.perPage', 1)
            ->assertJsonPath('data.0.id', $qualified);
        foreach (self::CONTACT_FIELDS as $field) {
            $this->assertArrayNotHasKey($field, $all->json('data.0'));
        }

        $this->getJson('/api/v1/crm/leads?status=qualified')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Lycée Bilingue');
        $this->getJson('/api/v1/crm/leads?status=inconnu')->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->getJson('/api/v1/crm/leads?per_page=500')->assertUnprocessable()->assertJsonValidationErrors('per_page');
    }

    public function test_one_lead_shows_its_customer_once_converted(): void
    {
        $customer = (string) Str::uuid();
        $lead = $this->insertLead($this->organizationId, ['status' => 'converted', 'converted_partner_id' => $customer, 'converted_at' => now()]);
        $this->actAs($this->memberWith($this->organizationId, ['crm.lead.read']), $this->organizationId);

        $this->getJson('/api/v1/crm/leads/'.$lead)->assertOk()
            ->assertJsonPath('data.status', 'converted')
            ->assertJsonPath('data.customerId', $customer)
            ->assertJsonMissingPath('data.email');
        $this->getJson('/api/v1/crm/leads/'.Str::uuid())->assertNotFound();
    }

    public function test_opportunities_are_read_by_lead_customer_or_id(): void
    {
        $customer = (string) Str::uuid();
        $lead = $this->insertLead($this->organizationId, ['status' => 'converted', 'converted_partner_id' => $customer]);
        $opportunity = $this->insertOpportunity($this->organizationId, $lead, ['result' => 'won', 'closed_at' => now()]);
        $this->actAs($this->memberWith($this->organizationId, ['crm.opportunity.read']), $this->organizationId);

        $this->getJson('/api/v1/crm/opportunities?lead_id='.$lead)->assertOk()->assertJsonPath('data.0.id', $opportunity);
        $this->getJson('/api/v1/crm/opportunities?customer_id='.$customer)->assertOk()
            ->assertJsonPath('data.0.result', 'won')
            ->assertJsonPath('data.0.customerId', $customer);
        $this->getJson('/api/v1/crm/opportunities/'.$opportunity)->assertOk()->assertJsonPath('data.stage', 'proposal');
        $this->getJson('/api/v1/crm/opportunities')->assertUnprocessable()->assertJsonValidationErrors(['lead_id', 'customer_id']);
    }

    public function test_screens_publish_lead_created_and_opportunity_outcome_events_once(): void
    {
        Event::fake([LeadCreated::class, OpportunityWon::class, OpportunityLost::class]);
        $user = $this->memberWith($this->organizationId, ['crm.lead.create', 'crm.opportunity.update']);
        $this->actAs($user, $this->organizationId);

        $this->post('/espace/afree_crm/prospects', $this->leadPayload())->assertRedirect();
        $leadId = (string) DB::table('crm_leads')->sole()->id;
        Event::assertDispatched(LeadCreated::class, fn (LeadCreated $e): bool => $e->leadId === $leadId
            && $e->organizationId === $this->organizationId
            && $e->actorUserId === $user->id);

        $opportunity = $this->insertOpportunity($this->organizationId, $leadId);
        $payload = ['title' => 'Fournitures de rentrée', 'stage' => 'negotiation', 'result' => 'won'];
        $this->patch('/espace/afree_crm/opportunites/'.$opportunity, $payload)->assertRedirect();
        $this->patch('/espace/afree_crm/opportunites/'.$opportunity, $payload)->assertRedirect();

        Event::assertDispatchedTimes(OpportunityWon::class, 1);
        Event::assertNotDispatched(OpportunityLost::class);
    }
}
