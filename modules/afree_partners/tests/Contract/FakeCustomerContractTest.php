<?php

declare(strict_types=1);

namespace Afree\Partners\Tests\Contract;

use Afree\Partners\Contracts\Services\CustomerCommand;
use Afree\Partners\Contracts\Services\CustomerQuery;
use Afree\Partners\Contracts\Services\PartnerSearch;
use Afree\Partners\Testing\InMemoryCustomerCommand;
use Afree\Partners\Testing\InMemoryCustomerQuery;
use Afree\Partners\Testing\InMemoryPartnerSearch;
use Afree\Partners\Testing\InMemoryPartnerStore;
use Tests\TestCase;

/**
 * Tâche E5 : rejoue les scénarios du contrat sur les faux en mémoire.
 *
 * Concepts POO : hérite des assertions de `TestCase` et réutilise le trait `CustomerContractScenarios`;
 * seuls les adaptateurs fournis changent par rapport au test de l'implémentation réelle.
 */
final class FakeCustomerContractTest extends TestCase
{
    use CustomerContractScenarios;

    private InMemoryPartnerStore $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->store = new InMemoryPartnerStore;
    }

    private function command(): CustomerCommand
    {
        return new InMemoryCustomerCommand($this->store);
    }

    private function query(): CustomerQuery
    {
        return new InMemoryCustomerQuery($this->store);
    }

    private function search(): PartnerSearch
    {
        return new InMemoryPartnerSearch($this->store);
    }
}
