<?php

declare(strict_types=1);

namespace Afree\Partners\Tests\Unit\Testing;

use Afree\Partners\Contracts\Dto\NewCustomerData;
use Afree\Partners\Contracts\Exceptions\DuplicatePartner;
use Afree\Partners\Contracts\Exceptions\PartnerArchived;
use Afree\Partners\Testing\InMemoryCustomerCommand;
use Afree\Partners\Testing\InMemoryCustomerQuery;
use Afree\Partners\Testing\InMemoryPartnerSearch;
use Afree\Partners\Testing\InMemoryPartnerStore;
use Afree\Partners\Testing\InMemoryPaymentTermQuery;
use PHPUnit\Framework\TestCase;

/**
 * Vérifie les faux en mémoire de recherche, de conditions de paiement et de création client.
 *
 * Concepts POO : hérite du `TestCase` PHPUnit ; les faux coopèrent par composition autour de `InMemoryPartnerStore`.
 */
final class InMemoryCommandTest extends TestCase
{
    private InMemoryPartnerStore $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->store = new InMemoryPartnerStore;
    }

    public function test_search_filters_by_term_role_organization_and_limit(): void
    {
        $this->store->addPartner('org-a', 'Beta SARL');
        $this->store->addPartner('org-a', 'Alpha SARL');
        $this->store->addPartner('org-a', 'Gamma SARL', isCustomer: false, isSupplier: true, tradeName: 'Chez Paul');
        $this->store->addPartner('org-b', 'Delta SARL');
        $search = new InMemoryPartnerSearch($this->store);

        $this->assertSame(['Alpha SARL', 'Beta SARL'], array_column($search->search('org-a', 'sarl', 'customer'), 'name'));
        $this->assertSame(['Alpha SARL'], array_column($search->search('org-a', '', 'customer', 1), 'name'));
        $this->assertSame(['Gamma SARL'], array_column($search->search('org-a', 'FRN-', 'supplier'), 'name'));
        $this->assertSame(['Gamma SARL'], array_column($search->search('org-a', 'paul', 'supplier'), 'name'));
    }

    public function test_payment_terms(): void
    {
        $active = $this->store->addPaymentTerm('org-a', 'J30', '30 jours', 30);
        $old = $this->store->addPaymentTerm('org-a', 'J90', '90 jours', 90, active: false);
        $client = $this->store->addPartner('org-a', 'Client', paymentTermId: $active);
        $terms = new InMemoryPaymentTermQuery($this->store);

        $this->assertSame([$active], array_column($terms->listActive('org-a'), 'id'));
        $this->assertSame(90, $terms->findById('org-a', $old)?->days);
        $this->assertNull($terms->findById('org-b', $active));
        $this->assertSame([], $terms->listActive('org-b'));
        $this->assertSame(30, (new InMemoryCustomerQuery($this->store))->findById('org-a', $client)?->paymentTermDays);
    }

    public function test_command_creates_an_active_customer(): void
    {
        $customer = (new InMemoryCustomerCommand($this->store))->create(
            'org-a',
            new NewCustomerData(' Ets Mbarga ', 1, 'demande-1', taxId: ' m123 ', email: 'A@B.CM', phone: ' '),
        );

        $this->assertSame(['Ets Mbarga', 'M123', 'a@b.cm', null], [$customer->name, $customer->taxId, $customer->email, $customer->phone]);
        $this->assertStringStartsWith('CLI-', $customer->reference);
        $this->assertTrue((new InMemoryCustomerQuery($this->store))->exists('org-a', $customer->id));
    }

    public function test_replaying_a_request_without_tax_id_creates_only_one_customer(): void
    {
        $command = new InMemoryCustomerCommand($this->store);
        $data = new NewCustomerData('Prospect', 1, 'crm:prospect:42:conversion');

        $first = $command->create('org-a', $data);
        $second = $command->create('org-a', $data);

        $this->assertSame($first->id, $second->id);
        $this->assertCount(1, $this->store->all('org-a'));
    }

    public function test_requests_are_not_deduplicated_by_name_or_across_organizations(): void
    {
        $command = new InMemoryCustomerCommand($this->store);
        $first = $command->create('org-a', new NewCustomerData('Prospect', 1, 'demande-a'));

        $this->assertNotSame($first->id, $command->create('org-a', new NewCustomerData('Prospect', 1, 'demande-b'))->id);
        $this->assertNotSame($first->id, $command->create('org-b', new NewCustomerData('Prospect', 1, 'demande-a'))->id);
    }

    public function test_command_adds_the_customer_role_to_an_active_supplier(): void
    {
        $id = $this->store->addPartner('org-a', 'Fournisseur', isCustomer: false, isSupplier: true, taxId: 'M123');
        $command = new InMemoryCustomerCommand($this->store);

        $customer = $command->create('org-a', new NewCustomerData('Autre nom', 1, 'demande-2', taxId: 'm123'));

        $this->assertSame([$id, 'Fournisseur'], [$customer->id, $customer->name]);
        $this->assertStringStartsWith('FRN-', $customer->reference);
        // Le même NIU dans une autre organisation crée une autre fiche.
        $this->assertNotSame($id, $command->create('org-b', new NewCustomerData('X', 1, 'demande-3', taxId: 'M123'))->id);
    }

    public function test_command_refuses_a_tax_id_already_used_by_a_customer(): void
    {
        $id = $this->store->addPartner('org-a', 'Client', taxId: 'M123');

        try {
            (new InMemoryCustomerCommand($this->store))->create('org-a', new NewCustomerData('Doublon', 1, 'demande-4', taxId: 'm123'));
            $this->fail('Le doublon doit être refusé.');
        } catch (DuplicatePartner $e) {
            $this->assertSame($id, $e->existingId);
        }
    }

    public function test_command_refuses_a_tax_id_of_an_archived_partner(): void
    {
        $id = $this->store->addPartner('org-a', 'Ancien', isCustomer: false, isSupplier: true, taxId: 'M123');
        $this->store->archive('org-a', $id);

        $this->expectException(PartnerArchived::class);
        (new InMemoryCustomerCommand($this->store))->create('org-a', new NewCustomerData('Ancien', 1, 'demande-5', taxId: 'M123'));
    }

    public function test_search_ignores_archived_partners(): void
    {
        $id = $this->store->addPartner('org-a', 'Mixte');
        $this->store->archive('org-a', $id);

        $this->assertSame([], (new InMemoryPartnerSearch($this->store))->search('org-a', 'mix', 'customer'));
    }
}
