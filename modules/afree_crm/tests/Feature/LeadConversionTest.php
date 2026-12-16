<?php

declare(strict_types=1);

namespace Afree\Crm\Tests\Feature;

use Afree\Crm\Application\Conversion\ConvertLead;
use Afree\Crm\Contracts\Events\LeadConverted;
use Afree\Crm\Tests\Support\ConversionFixtures;
use Afree\Crm\Tests\Support\CrmTestHelpers;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\TestCase;

final class LeadConversionTest extends TestCase
{
    use ConversionFixtures;
    use CrmTestHelpers;
    use RefreshDatabase;

    private const NIU = 'M012300004567A';

    private string $organizationId;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('t', 32))]);
        $this->app->setLocale('fr');
        $this->organizationId = $this->organization();
        $this->fakePartners();
        $this->user = $this->memberWith($this->organizationId, ['crm.lead.read', 'crm.lead.update', 'crm.lead.convert']);
        $this->actAs($this->user, $this->organizationId);
        Event::fake([LeadConverted::class]);
    }

    private function convert(string $leadId, array $data = []): \Illuminate\Testing\TestResponse
    {
        return $this->post('/espace/afree_crm/prospects/'.$leadId.'/conversion', $data + ['mode' => 'create']);
    }

    public function test_qualified_lead_becomes_one_customer_and_keeps_its_crm_history(): void
    {
        $leadId = $this->insertLead($this->organizationId);

        $this->convert($leadId)->assertRedirect('/espace/afree_crm/prospects/'.$leadId);

        $this->assertSame(1, $this->customerCount($this->organizationId));
        $customer = $this->partners->all($this->organizationId)[0];
        $this->assertSame('École Les Acacias', $customer->name);
        $this->assertSame('julie@acacias.test', $customer->email);

        $lead = $this->lead($leadId);
        $this->assertSame($customer->id, $lead->converted_partner_id);
        $this->assertSame('converted', $lead->status);
        $this->assertSame($this->user->id, (int) $lead->converted_by);
        $this->assertNotNull($lead->converted_at);
        // L'historique CRM reste intact : besoin, contact et origine ne sont ni effacés ni déplacés.
        $this->assertSame('Cahiers et stylos pour la rentrée.', $lead->need);
        $this->assertSame('Julie Nguema', $lead->contact_name);
        $this->assertSame('Recommandation', $lead->source);

        Event::assertDispatchedTimes(LeadConverted::class, 1);
        Event::assertDispatched(LeadConverted::class, fn (LeadConverted $e): bool => $e->leadId === $leadId
            && $e->customerId === $customer->id && $e->reused === false && $e->organizationId === $this->organizationId);

        $this->get('/espace/afree_crm/prospects/'.$leadId)
            ->assertOk()
            ->assertSee('La fiche client n’est pas accessible depuis ce compte.')
            ->assertDontSee('espace/afree_partners/fiche/'.$customer->id, false)
            ->assertDontSee('/conversion"', false);
    }

    public function test_replaying_the_conversion_never_creates_a_second_customer(): void
    {
        $leadId = $this->insertLead($this->organizationId);

        $this->convert($leadId);
        $this->convert($leadId)->assertSessionHas('module_status', 'Ce prospect est déjà converti : le client existant est conservé.');
        $this->convert($leadId);

        $this->assertSame(1, $this->customerCount($this->organizationId));
        Event::assertDispatchedTimes(LeadConverted::class, 1);
    }

    public function test_retry_after_partners_already_answered_reuses_the_same_customer(): void
    {
        $leadId = $this->insertLead($this->organizationId);
        // Partenaires a déjà traité cette demande (réponse perdue côté CRM) : même requestId, même fiche.
        $existing = $this->partners->addPartner($this->organizationId, 'École Les Acacias');
        $this->partners->rememberRequest($this->organizationId, ConvertLead::requestId($leadId), $existing);

        $this->convert($leadId);

        $this->assertSame(1, $this->customerCount($this->organizationId));
        $this->assertSame($existing, $this->lead($leadId)->converted_partner_id);
    }

    public function test_similar_customer_is_proposed_but_never_merged_on_name_alone(): void
    {
        $existing = $this->partners->addPartner($this->organizationId, 'École Les Acacias');
        $leadId = $this->insertLead($this->organizationId);

        $this->get('/espace/afree_crm/prospects/'.$leadId.'/conversion')
            ->assertOk()
            ->assertSee('Clients qui ressemblent à ce prospect')
            ->assertSee('value="'.$existing.'"', false)
            ->assertSee('Rattacher à ce client');
        $this->assertNull($this->lead($leadId)->converted_partner_id);

        // L'utilisateur choisit la fiche existante : aucun client n'est créé.
        $this->convert($leadId, ['mode' => 'existing', 'partner_id' => $existing])->assertRedirect();

        $this->assertSame(1, $this->customerCount($this->organizationId));
        $this->assertSame($existing, $this->lead($leadId)->converted_partner_id);
        Event::assertDispatched(LeadConverted::class, fn (LeadConverted $e): bool => $e->reused === true);
    }

    public function test_duplicate_tax_id_asks_the_user_before_linking_the_existing_customer(): void
    {
        $existing = $this->partners->addPartner($this->organizationId, 'Acacias SARL', taxId: self::NIU);
        $leadId = $this->insertLead($this->organizationId);

        $this->convert($leadId, ['tax_id' => self::NIU])
            ->assertRedirect('/espace/afree_crm/prospects/'.$leadId.'/conversion')
            ->assertSessionHas('crm_conversion_problem.outcome', 'duplicate_tax_id')
            ->assertSessionHas('crm_conversion_problem.customer_id', $existing);
        $this->assertNull($this->lead($leadId)->converted_partner_id);
        Event::assertNotDispatched(LeadConverted::class);

        $this->convert($leadId, ['mode' => 'existing', 'partner_id' => $existing]);

        $this->assertSame(1, $this->customerCount($this->organizationId));
        $this->assertSame($existing, $this->lead($leadId)->converted_partner_id);
    }

    public function test_archived_customer_is_shown_with_its_link_and_not_reactivated_by_the_crm(): void
    {
        $archived = $this->partners->addPartner($this->organizationId, 'Acacias SARL', taxId: self::NIU);
        $this->partners->archive($this->organizationId, $archived);
        $leadId = $this->insertLead($this->organizationId);

        $this->convert($leadId, ['tax_id' => self::NIU])
            ->assertSessionHas('crm_conversion_problem.outcome', 'archived')
            ->assertSessionHas('crm_conversion_problem.customer_url', url('espace/afree_partners/fiche/'.$archived));

        $this->get('/espace/afree_crm/prospects/'.$leadId.'/conversion')
            ->assertSee('Réactivez-la dans le module Partenaires')
            ->assertSee('espace/afree_partners/fiche/'.$archived, false);

        $this->convert($leadId, ['mode' => 'existing', 'partner_id' => $archived])
            ->assertSessionHas('crm_conversion_problem.outcome', 'archived');

        $lead = $this->lead($leadId);
        $this->assertNull($lead->converted_partner_id);
        $this->assertSame('qualified', $lead->status);
        $this->assertSame(1, $this->customerCount($this->organizationId));
    }

    public function test_only_qualified_leads_can_be_converted(): void
    {
        $leadId = $this->insertLead($this->organizationId, ['status' => 'new']);

        $this->convert($leadId)->assertSessionHas('crm_conversion_problem.outcome', 'not_convertible');

        $this->assertSame(0, $this->customerCount($this->organizationId));
        $this->assertSame('new', $this->lead($leadId)->status);
    }

    public function test_conversion_requires_the_crm_lead_convert_permission(): void
    {
        $leadId = $this->insertLead($this->organizationId);
        $reader = $this->memberWith($this->organizationId, ['crm.lead.read', 'crm.lead.update']);
        $this->actAs($reader, $this->organizationId);

        $this->get('/espace/afree_crm/prospects/'.$leadId)->assertOk()->assertDontSee('Convertir en client');
        $this->get('/espace/afree_crm/prospects/'.$leadId.'/conversion')->assertForbidden();
        $this->convert($leadId)->assertForbidden();
        $this->postJson('/api/v1/crm/leads/'.$leadId.'/convert', ['mode' => 'create'])->assertForbidden();

        $this->assertSame(0, $this->customerCount($this->organizationId));
    }

    public function test_lead_or_customer_of_another_organization_is_never_reachable(): void
    {
        $otherOrganization = $this->organization();
        $foreignLead = $this->insertLead($otherOrganization);
        $this->convert($foreignLead)->assertNotFound();
        $this->assertSame(0, $this->customerCount($otherOrganization));

        $foreignCustomer = $this->partners->addPartner($otherOrganization, 'Client ailleurs');
        $leadId = $this->insertLead($this->organizationId);
        $this->convert($leadId, ['mode' => 'existing', 'partner_id' => $foreignCustomer])
            ->assertSessionHas('crm_conversion_problem.outcome', 'customer_not_found');
        $this->assertNull($this->lead($leadId)->converted_partner_id);
    }

    public function test_choosing_an_existing_customer_requires_a_valid_identifier(): void
    {
        $leadId = $this->insertLead($this->organizationId);

        $this->convert($leadId, ['mode' => 'existing'])->assertSessionHasErrors('partner_id');
        $this->convert($leadId, ['mode' => 'existing', 'partner_id' => 'pas-un-uuid'])->assertSessionHasErrors('partner_id');
        $this->convert($leadId, ['mode' => 'existing', 'partner_id' => (string) Str::uuid()])
            ->assertSessionHas('crm_conversion_problem.outcome', 'customer_not_found');
    }

    public function test_editing_a_converted_lead_keeps_it_converted(): void
    {
        $leadId = $this->insertLead($this->organizationId);
        $this->convert($leadId);
        $customerId = $this->lead($leadId)->converted_partner_id;

        $this->patch('/espace/afree_crm/prospects/'.$leadId, $this->leadPayload(['status' => 'new', 'need' => 'Nouveau besoin.']))
            ->assertRedirect();

        $lead = $this->lead($leadId);
        $this->assertSame('converted', $lead->status);
        $this->assertSame($customerId, $lead->converted_partner_id);
        $this->assertSame('Nouveau besoin.', $lead->need);
    }

    public function test_api_converts_once_and_returns_the_customer_link_without_contact_data(): void
    {
        $leadId = $this->insertLead($this->organizationId);
        $url = '/api/v1/crm/leads/'.$leadId.'/convert';

        $first = $this->postJson($url, ['mode' => 'create'])
            ->assertCreated()
            ->assertJsonPath('outcome', 'converted')
            ->assertJsonPath('reused', false)
            ->assertJsonMissingPath('email')
            ->assertJsonMissingPath('phone');
        $customerId = $first->json('customerId');
        $this->assertSame(url('espace/afree_partners/fiche/'.$customerId), $first->json('customerUrl'));

        $this->postJson($url, ['mode' => 'create'])
            ->assertOk()
            ->assertJsonPath('outcome', 'already_converted')
            ->assertJsonPath('customerId', $customerId);

        $this->assertSame(1, $this->customerCount($this->organizationId));
    }

    public function test_api_reports_conflicts_with_stable_codes(): void
    {
        $existing = $this->partners->addPartner($this->organizationId, 'Acacias SARL', taxId: self::NIU);
        $leadId = $this->insertLead($this->organizationId);

        $this->postJson('/api/v1/crm/leads/'.$leadId.'/convert', ['mode' => 'create', 'tax_id' => self::NIU])
            ->assertStatus(409)
            ->assertJsonPath('outcome', 'duplicate_tax_id')
            ->assertJsonPath('customerId', $existing);

        $this->postJson('/api/v1/crm/leads/'.$leadId.'/convert', ['mode' => 'existing', 'partner_id' => (string) Str::uuid()])
            ->assertStatus(422)
            ->assertJsonPath('outcome', 'customer_not_found');
    }
}
