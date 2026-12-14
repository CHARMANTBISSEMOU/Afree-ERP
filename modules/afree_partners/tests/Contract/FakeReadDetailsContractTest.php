<?php

declare(strict_types=1);

namespace Afree\Partners\Tests\Contract;

use Afree\Partners\Contracts\Dto\AddressSummary;
use Afree\Partners\Contracts\Services\CustomerQuery;
use Afree\Partners\Contracts\Services\PaymentTermQuery;
use Afree\Partners\Contracts\Services\SupplierQuery;
use Afree\Partners\Testing\InMemoryCustomerQuery;
use Afree\Partners\Testing\InMemoryPartnerStore;
use Afree\Partners\Testing\InMemoryPaymentTermQuery;
use Afree\Partners\Testing\InMemorySupplierQuery;
use Tests\TestCase;

/** Concepts POO / PHP utilisés : héritage de TestCase et trait de scénarios. */
final class FakeReadDetailsContractTest extends TestCase
{
    use ReadDetailsScenarios;

    private InMemoryPartnerStore $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->store = new InMemoryPartnerStore;
    }

    private function customers(): CustomerQuery
    {
        return new InMemoryCustomerQuery($this->store);
    }

    private function suppliers(): SupplierQuery
    {
        return new InMemorySupplierQuery($this->store);
    }

    private function terms(): PaymentTermQuery
    {
        return new InMemoryPaymentTermQuery($this->store);
    }

    private function addTerm(string $org, string $code, int $days, bool $active = true): string
    {
        return $this->store->addPaymentTerm($org, $code, $code, $days, $active);
    }

    private function addPartner(string $org, ?string $termId, ?AddressSummary $billing, ?AddressSummary $shipping): string
    {
        return $this->store->addPartner($org, 'Ets Mbarga', isSupplier: true, paymentTermId: $termId, billingAddress: $billing, shippingAddress: $shipping);
    }
}
