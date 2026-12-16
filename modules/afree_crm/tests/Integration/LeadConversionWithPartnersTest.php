<?php

declare(strict_types=1);

namespace Afree\Crm\Tests\Integration;

use Afree\Crm\Application\Conversion\ConversionDecision;
use Afree\Crm\Application\Conversion\ConvertLead;
use Afree\Crm\Tests\Support\ConversionFixtures;
use Afree\Crm\Tests\Support\CrmTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Preuve avec le VRAI module Partenaires (pas de faux) : un seul client, historique conservé, rejeu sans doublon.
 * Lancer avec AFREE_ENABLE_PARTNERS_PILOT=true, sinon le test est ignoré.
 */
final class LeadConversionWithPartnersTest extends TestCase
{
    use ConversionFixtures;
    use CrmTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        if (! Schema::hasTable('partners_partners') || ! Schema::hasTable('partners_customer_requests')) {
            $this->markTestSkipped('Module Partenaires non chargé : lancez avec AFREE_ENABLE_PARTNERS_PILOT=true.');
        }
    }

    public function test_web_conversion_opens_the_real_partner_card_only_for_authorized_reader(): void
    {
        $this->withoutVite();
        $org = $this->organization();
        $lead = $this->insertLead($org);
        $writer = $this->memberWith($org, ['crm.lead.read', 'crm.lead.convert']);
        $path = '/espace/afree_crm/prospects/'.$lead;

        $this->actAs($writer, $org)->post($path.'/conversion', ['mode' => 'create'])->assertRedirect($path);
        $this->post($path.'/conversion', ['mode' => 'create'])->assertRedirect($path);
        $customer = (string) $this->lead($lead)->converted_partner_id;
        $url = route('partners.show', $customer);
        $this->get($path)->assertOk()->assertSee('La fiche client n’est pas accessible depuis ce compte.')
            ->assertDontSee($url, false);
        $this->get($url)->assertForbidden();

        $reader = $this->memberWith($org, [
            'crm.lead.read', 'afree.modules.afree_partners.read', 'partners.customer.read',
        ]);
        $this->actAs($reader, $org)->get($path)->assertOk()->assertSee('Ouvrir la fiche client')
            ->assertSee($url, false);
        $this->get($url)->assertOk()->assertSee('École Les Acacias');
        $this->assertDatabaseCount('partners_partners', 1);
    }

    public function test_real_partners_module_creates_exactly_one_customer_even_when_replayed(): void
    {
        $organizationId = $this->organization();
        $user = $this->memberWith($organizationId, ['crm.lead.convert']);
        $leadId = $this->insertLead($organizationId);
        $convert = $this->app->make(ConvertLead::class);

        $first = $convert->handle($organizationId, $leadId, $user->id, ConversionDecision::create());
        $replay = $convert->handle($organizationId, $leadId, $user->id, ConversionDecision::create());

        // Rejeu après une perte de lien côté CRM : Partenaires retrouve la demande par son requestId.
        DB::table('crm_leads')->where('id', $leadId)->update(['converted_partner_id' => null, 'status' => 'qualified']);
        $retry = $convert->handle($organizationId, $leadId, $user->id, ConversionDecision::create());

        $this->assertSame($first->customerId, $replay->customerId);
        $this->assertSame($first->customerId, $retry->customerId);
        $this->assertSame(1, DB::table('partners_partners')->where('organization_id', $organizationId)->count());
        $this->assertSame(1, DB::table('partners_customer_requests')
            ->where('organization_id', $organizationId)
            ->where('request_id', ConvertLead::requestId($leadId))
            ->count());

        $lead = $this->lead($leadId);
        $this->assertSame('converted', $lead->status);
        $this->assertSame($first->customerId, $lead->converted_partner_id);
        $this->assertSame('Cahiers et stylos pour la rentrée.', $lead->need);
    }
}
