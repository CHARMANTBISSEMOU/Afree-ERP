<?php

declare(strict_types=1);

namespace Afree\Crm\Tests\Feature;

use Afree\Crm\Tests\Support\CrmTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class LeadScreensTest extends TestCase
{
    use CrmTestHelpers;
    use RefreshDatabase;

    private string $organizationId;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('t', 32))]);
        $this->app->setLocale('fr');
        $this->organizationId = $this->organization();
    }

    public function test_lead_can_be_created_listed_and_contact_links_only_open_apps(): void
    {
        $user = $this->memberWith($this->organizationId, ['crm.lead.read', 'crm.lead.create', 'crm.lead.update']);
        $this->actAs($user, $this->organizationId);

        $response = $this->post('/espace/afree_crm/prospects', $this->leadPayload([
            'email' => ' Julie@Acacias.Test ',
            'phone' => '+237 670-12.34.56',
        ]));
        $response->assertRedirect();

        $lead = DB::table('crm_leads')->sole();
        $this->assertSame($this->organizationId, $lead->organization_id);
        $this->assertSame('julie@acacias.test', $lead->email);
        $this->assertSame('+237670123456', $lead->phone);
        $this->assertSame($user->id, (int) $lead->owner_user_id);

        $this->get('/espace/afree_crm/prospects')
            ->assertOk()
            ->assertSee('École Les Acacias')
            ->assertSee('Julie Nguema');

        $this->get('/espace/afree_crm/prospects/'.$lead->id)
            ->assertOk()
            ->assertSee('href="tel:+237670123456"', false)
            ->assertSee('href="mailto:julie@acacias.test"', false)
            ->assertSee('href="https://wa.me/237670123456"', false)
            ->assertDontSee('Envoyé');
    }

    public function test_email_phone_and_whatsapp_are_optional_and_validated_independently(): void
    {
        $user = $this->memberWith($this->organizationId, ['crm.lead.create']);
        $this->actAs($user, $this->organizationId);

        $this->postJson('/espace/afree_crm/prospects', $this->leadPayload([
            'email' => 'adresse-invalide',
            'phone' => '+237670123456',
            'whatsapp_phone' => null,
        ]))->assertUnprocessable()->assertJsonValidationErrors(['email'])->assertJsonMissingValidationErrors(['phone', 'whatsapp_phone']);

        $this->postJson('/espace/afree_crm/prospects', $this->leadPayload([
            'email' => 'julie@acacias.test',
            'phone' => 'aucun-numero',
            'whatsapp_phone' => 'abc',
        ]))->assertUnprocessable()->assertJsonValidationErrors(['phone', 'whatsapp_phone'])->assertJsonMissingValidationErrors(['email']);

        $this->post('/espace/afree_crm/prospects', $this->leadPayload([
            'email' => null,
            'phone' => null,
            'whatsapp_phone' => null,
        ]))->assertRedirect();
        $this->assertSame(1, DB::table('crm_leads')->whereNull('email')->whereNull('phone')->whereNull('whatsapp_phone')->count());
    }

    public function test_prospect_can_be_updated_and_search_is_limited_to_the_active_organization(): void
    {
        $user = $this->memberWith($this->organizationId, ['crm.lead.read', 'crm.lead.create', 'crm.lead.update']);
        $this->actAs($user, $this->organizationId);
        $this->post('/espace/afree_crm/prospects', $this->leadPayload())->assertRedirect();
        $lead = DB::table('crm_leads')->sole();

        $this->patch('/espace/afree_crm/prospects/'.$lead->id, $this->leadPayload([
            'name' => 'Collège du Centre',
            'status' => 'contacted',
            'email' => 'contact@college.test',
            'owner_user_id' => null,
        ]))->assertRedirect('/espace/afree_crm/prospects/'.$lead->id);

        $this->assertDatabaseHas('crm_leads', [
            'id' => $lead->id,
            'organization_id' => $this->organizationId,
            'name' => 'Collège du Centre',
            'status' => 'contacted',
            'owner_user_id' => null,
        ]);
        $this->get('/espace/afree_crm/prospects?q=coll%C3%A8ge')->assertOk()->assertSee('Collège du Centre');
        $this->get('/espace/afree_crm/prospects?q=ecole')->assertOk()->assertDontSee('Collège du Centre');

        $otherOrganization = $this->organization();
        $reader = $this->memberWith($otherOrganization, ['crm.lead.read']);
        $this->actAs($reader, $otherOrganization)
            ->get('/espace/afree_crm/prospects/'.$lead->id)
            ->assertNotFound();
    }

    public function test_member_without_create_permission_cannot_create_a_prospect(): void
    {
        $reader = $this->memberWith($this->organizationId, ['crm.lead.read']);
        $this->actAs($reader, $this->organizationId)
            ->post('/espace/afree_crm/prospects', $this->leadPayload())
            ->assertForbidden();

        $this->assertSame(0, DB::table('crm_leads')->count());

        $memberWithoutRead = $this->memberWith($this->organizationId, []);
        $this->actAs($memberWithoutRead, $this->organizationId)
            ->get('/espace/afree_crm/prospects')
            ->assertForbidden();
    }

    public function test_responsible_person_must_be_a_member_of_the_active_organization(): void
    {
        $user = $this->memberWith($this->organizationId, ['crm.lead.create']);
        $otherOrganization = $this->organization();
        $outsideMember = $this->memberWith($otherOrganization, ['crm.lead.create']);

        $this->actAs($user, $this->organizationId)
            ->postJson('/espace/afree_crm/prospects', $this->leadPayload(['owner_user_id' => $outsideMember->id]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['owner_user_id']);

        $this->assertSame(0, DB::table('crm_leads')->where('organization_id', $this->organizationId)->count());
    }

    public function test_inactive_module_is_not_reachable_even_when_route_is_known(): void
    {
        $user = $this->memberWith($this->organizationId, ['crm.lead.read']);
        DB::table('base_module_installations')
            ->where('organization_id', $this->organizationId)
            ->where('module_id', 'afree_crm')
            ->update(['state' => 'installed']);

        $this->actAs($user, $this->organizationId)
            ->get('/espace/afree_crm/prospects')
            ->assertNotFound();
    }

    public function test_whatsapp_action_is_not_shown_when_international_number_is_unknown(): void
    {
        $user = $this->memberWith($this->organizationId, ['crm.lead.read', 'crm.lead.create']);
        $this->actAs($user, $this->organizationId);
        $this->post('/espace/afree_crm/prospects', $this->leadPayload([
            'phone' => '670123456',
            'whatsapp_phone' => '670123456',
        ]))->assertRedirect();
        $lead = DB::table('crm_leads')->sole();

        $this->get('/espace/afree_crm/prospects/'.$lead->id)
            ->assertOk()
            ->assertSee('href="tel:670123456"', false)
            ->assertDontSee('wa.me/');
    }
}
