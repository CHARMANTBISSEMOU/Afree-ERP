<?php

declare(strict_types=1);

namespace Afree\Crm\Tests\Feature;

use Afree\Crm\Security\CrmGate;
use Afree\Crm\Tests\Support\ConversionFixtures;
use Afree\Crm\Tests\Support\CrmTestHelpers;
use Afree\Crm\Tests\Support\OpportunityFixtures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Sécurité par organisation et par rôle, sur toutes les pages et routes d'API de lecture du CRM.
 * Chaque route : 200 avec le bon droit, 403 sans ce droit, 404 pour une donnée d'une autre organisation,
 * et 404 quand le module CRM n'est pas actif pour l'organisation.
 */
final class CrmSecurityTest extends TestCase
{
    use ConversionFixtures;
    use CrmTestHelpers;
    use OpportunityFixtures;
    use RefreshDatabase;

    private string $organizationId;

    private string $leadId;

    private string $opportunityId;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('t', 32))]);
        $this->app->setLocale('fr');
        $this->fakePartners();
        $this->organizationId = $this->organization();
        $this->leadId = $this->insertLead($this->organizationId);
        $this->opportunityId = $this->insertOpportunity($this->organizationId, $this->leadId);
    }

    /** @return array<string, array{string, string}> route lue => droit exigé */
    private function readRoutes(string $lead, string $opportunity): array
    {
        return [
            'liste des prospects' => ['/espace/afree_crm/prospects', 'crm.lead.read'],
            'fiche prospect' => ['/espace/afree_crm/prospects/'.$lead, 'crm.lead.read'],
            'nouveau prospect' => ['/espace/afree_crm/prospects/nouveau', 'crm.lead.create'],
            'modifier prospect' => ['/espace/afree_crm/prospects/'.$lead.'/modifier', 'crm.lead.update'],
            'conversion' => ['/espace/afree_crm/prospects/'.$lead.'/conversion', 'crm.lead.convert'],
            'liste des opportunités' => ['/espace/afree_crm/opportunites', 'crm.opportunity.read'],
            'fiche opportunité' => ['/espace/afree_crm/opportunites/'.$opportunity, 'crm.opportunity.read'],
            'nouvelle opportunité' => ['/espace/afree_crm/opportunites/nouvelle', 'crm.opportunity.create'],
            'modifier opportunité' => ['/espace/afree_crm/opportunites/'.$opportunity.'/modifier', 'crm.opportunity.update'],
            'API prospects' => ['/api/v1/crm/leads', 'crm.lead.read'],
            'API prospect' => ['/api/v1/crm/leads/'.$lead, 'crm.lead.read'],
            'API opportunités' => ['/api/v1/crm/opportunities?lead_id='.$lead, 'crm.opportunity.read'],
            'API opportunité' => ['/api/v1/crm/opportunities/'.$opportunity, 'crm.opportunity.read'],
        ];
    }

    public function test_missing_crm_tables_show_an_actionable_message(): void
    {
        $this->actAs($this->memberWith($this->organizationId, CrmGate::CODES), $this->organizationId);

        Schema::rename('crm_opportunities', 'crm_opportunities_indisponible');
        try {
            $this->get('/espace/afree_crm/prospects')->assertOk();
            $this->get('/espace/afree_crm/opportunites')->assertStatus(503)
                ->assertSee('Une mise à jour de la base de données est nécessaire.');
        } finally {
            Schema::rename('crm_opportunities_indisponible', 'crm_opportunities');
        }

        Schema::rename('crm_leads', 'crm_leads_indisponible');
        try {
            $this->get('/espace/afree_crm/prospects')->assertStatus(503)
                ->assertSee('Une mise à jour de la base de données est nécessaire.')
                ->assertDontSee('SQLSTATE');
            $this->getJson('/api/v1/crm/leads')->assertStatus(503)
                ->assertHeader('Content-Type', 'application/problem+json')
                ->assertJsonPath('status', 503);
        } finally {
            Schema::rename('crm_leads_indisponible', 'crm_leads');
        }

        $this->get('/espace/afree_crm/prospects')->assertOk();
    }

    public function test_each_route_requires_its_own_permission(): void
    {
        foreach ($this->readRoutes($this->leadId, $this->opportunityId) as $label => [$url, $permission]) {
            $allowed = $this->memberWith($this->organizationId, [$permission]);
            $this->actAs($allowed, $this->organizationId)->getJson($url)->assertOk();

            $others = array_values(array_diff(CrmGate::CODES, [$permission]));
            $denied = $this->memberWith($this->organizationId, $others);
            $status = $this->actAs($denied, $this->organizationId)->getJson($url)->status();
            $this->assertSame(403, $status, $label.' doit exiger '.$permission);
        }
    }

    public function test_records_of_another_organization_are_not_found_even_with_every_permission(): void
    {
        $other = $this->organization();
        $foreignLead = $this->insertLead($other);
        $foreignOpportunity = $this->insertOpportunity($other, $foreignLead);
        $user = $this->memberWith($this->organizationId, CrmGate::CODES);
        $this->actAs($user, $this->organizationId);

        foreach ($this->readRoutes($foreignLead, $foreignOpportunity) as $label => [$url]) {
            if (! str_contains($url, $foreignLead) && ! str_contains($url, $foreignOpportunity)) {
                continue;
            }
            if (str_contains($url, '?lead_id=')) {
                $this->getJson($url)->assertOk()->assertExactJson(['data' => []]);

                continue;
            }
            $this->assertSame(404, $this->getJson($url)->status(), $label);
        }

        $this->postJson('/api/v1/crm/leads/'.$foreignLead.'/convert', ['mode' => 'create'])->assertNotFound();
        $this->patch('/espace/afree_crm/opportunites/'.$foreignOpportunity, ['title' => 'Piratée', 'stage' => 'new'])->assertNotFound();
        $this->assertSame('Fournitures de rentrée', DB::table('crm_opportunities')->where('id', $foreignOpportunity)->value('title'));
        $this->assertSame(0, $this->customerCount($other));
    }

    public function test_member_of_another_organization_cannot_switch_to_it_by_session(): void
    {
        $other = $this->organization();
        $stranger = $this->memberWith($other, CrmGate::CODES);

        $status = $this->actAs($stranger, $this->organizationId)->getJson('/api/v1/crm/leads/'.$this->leadId)->status();

        $this->assertContains($status, [403, 404]);
    }

    public function test_every_route_is_closed_when_the_crm_module_is_not_active(): void
    {
        $user = $this->memberWith($this->organizationId, CrmGate::CODES);
        DB::table('base_module_installations')
            ->where('organization_id', $this->organizationId)
            ->where('module_id', 'afree_crm')
            ->update(['state' => 'installed']); // installé mais désactivé
        $this->actAs($user, $this->organizationId);

        foreach ($this->readRoutes($this->leadId, $this->opportunityId) as $label => [$url]) {
            $this->assertSame(404, $this->getJson($url)->status(), $label);
        }
    }
}
