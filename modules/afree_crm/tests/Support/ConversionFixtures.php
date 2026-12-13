<?php

declare(strict_types=1);

namespace Afree\Crm\Tests\Support;

use Afree\Partners\Contracts\Services\CustomerCommand;
use Afree\Partners\Contracts\Services\CustomerQuery;
use Afree\Partners\Contracts\Services\PartnerSearch;
use Afree\Partners\Testing\InMemoryCustomerCommand;
use Afree\Partners\Testing\InMemoryCustomerQuery;
use Afree\Partners\Testing\InMemoryPartnerSearch;
use Afree\Partners\Testing\InMemoryPartnerStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Faux module Partenaires (fournis par le Groupe 2) et prospects prêts à convertir.
 * Ces tests vérifient le comportement du CRM ; la preuve avec le vrai module est dans
 * tests/Integration/LeadConversionWithPartnersTest.php.
 */
trait ConversionFixtures
{
    protected InMemoryPartnerStore $partners;

    protected function fakePartners(): InMemoryPartnerStore
    {
        $this->partners = new InMemoryPartnerStore;
        $this->app->instance(CustomerCommand::class, new InMemoryCustomerCommand($this->partners));
        $this->app->instance(CustomerQuery::class, new InMemoryCustomerQuery($this->partners));
        $this->app->instance(PartnerSearch::class, new InMemoryPartnerSearch($this->partners));

        return $this->partners;
    }

    /** @param array<string, mixed> $overrides */
    protected function insertLead(string $organizationId, array $overrides = []): string
    {
        $id = (string) Str::uuid();
        DB::table('crm_leads')->insert(array_replace([
            'id' => $id,
            'organization_id' => $organizationId,
            'name' => 'École Les Acacias',
            'contact_name' => 'Julie Nguema',
            'email' => 'julie@acacias.test',
            'phone' => '+237670123456',
            'whatsapp_phone' => null,
            'need' => 'Cahiers et stylos pour la rentrée.',
            'source' => 'Recommandation',
            'owner_user_id' => null,
            'status' => 'qualified',
            'converted_partner_id' => null,
            'created_by' => null,
            'updated_by' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));

        return $id;
    }

    protected function lead(string $id): object
    {
        return DB::table('crm_leads')->where('id', $id)->sole();
    }

    protected function customerCount(string $organizationId): int
    {
        return count($this->partners->all($organizationId));
    }
}
