<?php

declare(strict_types=1);

namespace Afree\Partners\Tests\Contract;

use Afree\Partners\Contracts\Dto\NewCustomerData;
use Afree\Partners\Contracts\Exceptions\DuplicatePartner;
use Afree\Partners\Contracts\Services\CustomerCommand;
use Afree\Partners\Contracts\Services\CustomerQuery;
use Afree\Partners\Contracts\Services\PartnerSearch;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Tâche E5 : les mêmes scénarios sont joués sur les faux et sur la vraie implémentation.
 *
 * Concepts POO / PHP utilisés :
 * - Trait : les tests sont écrits une fois et inclus dans deux classes de test.
 * - Méthodes abstraites : chaque classe dit quelle implémentation tester.
 */
trait CustomerContractScenarios
{
    abstract private function command(): CustomerCommand;

    abstract private function query(): CustomerQuery;

    abstract private function search(): PartnerSearch;

    public function test_created_customer_can_be_read_and_found(): void
    {
        $org = (string) Str::uuid();
        $created = $this->command()->create($org, new NewCustomerData(name: ' Acacias ', actorUserId: 1, requestId: 'contrat-1', taxId: ' m01x '));

        $this->assertSame('M01X', $created->taxId);
        $this->assertEquals($created, $this->query()->findById($org, $created->id));
        $this->assertEquals($created, $this->query()->requireActive($org, $created->id));
        $this->assertSame($created->id, $this->search()->search($org, 'acac', 'customer')[0]->id);
    }

    public function test_another_organization_sees_nothing(): void
    {
        $org = (string) Str::uuid();
        $other = (string) Str::uuid();
        $created = $this->command()->create($org, new NewCustomerData(name: 'Acacias', actorUserId: 1, requestId: 'contrat-2'));

        $this->assertNull($this->query()->findById($other, $created->id));
        $this->assertFalse($this->query()->exists($other, $created->id));
        $this->assertSame([], $this->search()->search($other, 'Acacias', 'customer'));
    }

    public function test_duplicate_tax_id_gives_the_existing_id(): void
    {
        $org = (string) Str::uuid();
        $first = $this->command()->create($org, new NewCustomerData(name: 'Acacias', actorUserId: 1, requestId: 'contrat-3', taxId: 'M01X'));

        try {
            $this->command()->create($org, new NewCustomerData(name: 'Autre', actorUserId: 1, requestId: 'contrat-4', taxId: 'm01x'));
            $this->fail('DuplicatePartner attendue.');
        } catch (DuplicatePartner $e) {
            $this->assertSame($first->id, $e->existingId);
        }
    }

    public function test_replaying_a_request_returns_the_same_customer(): void
    {
        $org = (string) Str::uuid();
        $data = new NewCustomerData(name: 'Prospect', actorUserId: 1, requestId: 'contrat-rejeu');

        $first = $this->command()->create($org, $data);

        $this->assertEquals($first, $this->command()->create($org, $data));
        $this->assertCount(1, $this->search()->search($org, 'Prospect', 'customer'));
    }

    public function test_invalid_data_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->command()->create((string) Str::uuid(), new NewCustomerData(name: '   ', actorUserId: 1, requestId: 'contrat-5'));
    }
}
