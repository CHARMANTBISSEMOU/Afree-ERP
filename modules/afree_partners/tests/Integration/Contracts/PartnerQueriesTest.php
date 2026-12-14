<?php

declare(strict_types=1);

namespace Afree\Partners\Tests\Integration\Contracts;

use Afree\Partners\Contracts\Dto\PartnerOption;
use Afree\Partners\Contracts\Dto\PartnerStatus;
use Afree\Partners\Contracts\Exceptions\PartnerArchived;
use Afree\Partners\Contracts\Exceptions\PartnerNotFound;
use Afree\Partners\Contracts\Services\CustomerQuery;
use Afree\Partners\Contracts\Services\PartnerSearch;
use Afree\Partners\Contracts\Services\SupplierQuery;
use Afree\Partners\Domain\Partner\Partner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Tâche E4 : intégration des contrats de lecture et de recherche avec les données persistées.
 *
 * Concepts POO : hérite de `TestCase`; les contrats sont injectés comme interfaces pour tester leurs adaptateurs réels.
 */
final class PartnerQueriesTest extends TestCase
{
    use RefreshDatabase;

    private string $org;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = (string) Str::uuid();
    }

    public function test_customer_is_read_only_in_its_organization_and_role(): void
    {
        $customer = Partner::factory()->forOrganization($this->org)->create();
        $query = $this->app->make(CustomerQuery::class);

        $summary = $query->requireActive($this->org, $customer->id);
        $this->assertSame($customer->reference, $summary->reference);
        $this->assertSame(PartnerStatus::Active, $summary->status);
        $this->assertNull($summary->billingAddress);
        $this->assertTrue($query->exists($this->org, $customer->id));

        $this->assertNull($query->findById((string) Str::uuid(), $customer->id));
        $this->assertFalse($query->exists($this->org, 'pas-un-uuid'));
        $this->assertNull($this->app->make(SupplierQuery::class)->findById($this->org, $customer->id));

        $this->expectException(PartnerNotFound::class);
        $query->requireActive((string) Str::uuid(), $customer->id);
    }

    public function test_archived_supplier_is_found_but_not_active(): void
    {
        $supplier = Partner::factory()->forOrganization($this->org)->supplier()->archived()->create();
        $query = $this->app->make(SupplierQuery::class);

        $this->assertSame(PartnerStatus::Archived, $query->findById($this->org, $supplier->id)?->status);
        $this->assertTrue($query->exists($this->org, $supplier->id));

        $this->expectException(PartnerArchived::class);
        $query->requireActive($this->org, $supplier->id);
    }

    public function test_search_ignores_case_and_keeps_only_active_partners_of_the_role(): void
    {
        $factory = Partner::factory()->forOrganization($this->org);
        $factory->create(['name' => 'Acacias Nord']);
        $factory->create(['name' => 'Baobab', 'trade_name' => 'Les ACACIAS']);
        $factory->archived()->create(['name' => 'Acacias archivé']);
        $factory->supplier()->create(['name' => 'Acacias fournisseur']);
        Partner::factory()->create(['name' => 'Acacias ailleurs']);
        $search = $this->app->make(PartnerSearch::class);

        $names = fn (array $options): array => array_map(fn (PartnerOption $o): string => $o->name, $options);
        $this->assertSame(['Acacias Nord', 'Baobab'], $names($search->search($this->org, 'aCaCiAs', 'customer')));
        $this->assertSame(['Acacias fournisseur'], $names($search->search($this->org, 'acacias', 'supplier')));
        $this->assertCount(1, $search->search($this->org, 'acacias', 'customer', 1));
    }

    public function test_search_treats_wildcards_as_plain_characters(): void
    {
        $factory = Partner::factory()->forOrganization($this->org);
        foreach (['Remise 100% SARL', 'Remise 1000 SARL', 'A_B', 'AXB', 'Oui!'] as $name) {
            $factory->create(['name' => $name]);
        }
        $search = $this->app->make(PartnerSearch::class);

        foreach (['100%' => 'Remise 100% SARL', 'a_b' => 'A_B', '!' => 'Oui!'] as $term => $expected) {
            $found = $search->search($this->org, (string) $term, 'customer');
            $this->assertCount(1, $found);
            $this->assertSame($expected, $found[0]->name);
        }
    }
}
