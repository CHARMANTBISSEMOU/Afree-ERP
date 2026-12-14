<?php

declare(strict_types=1);

namespace Afree\Partners\Tests\Unit\Testing;

use Afree\Partners\Contracts\Dto\PartnerStatus;
use Afree\Partners\Contracts\Exceptions\PartnerArchived;
use Afree\Partners\Contracts\Exceptions\PartnerNotFound;
use Afree\Partners\Testing\InMemoryCustomerQuery;
use Afree\Partners\Testing\InMemoryPartnerStore;
use Afree\Partners\Testing\InMemorySupplierQuery;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\TestCase;

/**
 * Vérifie les faux en mémoire de lecture client/fournisseur et leurs règles d'organisation et de statut.
 *
 * Concepts POO : hérite du `TestCase` PHPUnit ; les deux adaptateurs partagent le même stockage par composition.
 */
final class InMemoryQueriesTest extends TestCase
{
    private InMemoryPartnerStore $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->store = new InMemoryPartnerStore;
    }

    public function test_queries_are_limited_to_the_organization_and_the_role(): void
    {
        $client = $this->store->addPartner('org-a', 'Client');
        $supplier = $this->store->addPartner('org-a', 'Fournisseur', isCustomer: false, isSupplier: true);
        $customers = new InMemoryCustomerQuery($this->store);
        $suppliers = new InMemorySupplierQuery($this->store);

        $this->assertSame('Client', $customers->findById('org-a', $client)?->name);
        $this->assertTrue($suppliers->exists('org-a', $supplier));
        $this->assertFalse($suppliers->exists('org-a', $client));
        $this->assertNull($customers->findById('org-a', $supplier));
        $this->assertNull($customers->findById('org-b', $client));
        $this->assertNull($suppliers->findById('org-b', $supplier));
        $this->expectException(PartnerNotFound::class);
        $customers->requireActive('org-b', $client);
    }

    public function test_archived_partner_is_readable_but_not_usable(): void
    {
        $id = $this->store->addPartner('org-a', 'Mixte', isSupplier: true);
        $this->store->archive('org-a', $id);

        $this->assertSame(PartnerStatus::Archived, (new InMemoryCustomerQuery($this->store))->findById('org-a', $id)?->status);
        $this->assertTrue((new InMemorySupplierQuery($this->store))->exists('org-a', $id));
        $this->expectException(PartnerArchived::class);
        (new InMemorySupplierQuery($this->store))->requireActive('org-a', $id);
    }

    public function test_reference_numbering_restarts_each_year(): void
    {
        $customers = new InMemoryCustomerQuery($this->store);

        try {
            Carbon::setTestNow('2026-12-31 12:00:00');
            $december = $this->store->addPartner('org-a', 'Décembre');
            Carbon::setTestNow('2027-01-01 12:00:00');
            $january = $this->store->addPartner('org-a', 'Janvier');
        } finally {
            Carbon::setTestNow();
        }

        $this->assertSame('CLI-2026-0001', $customers->findById('org-a', $december)?->reference);
        $this->assertSame('CLI-2027-0001', $customers->findById('org-a', $january)?->reference);
    }
}
