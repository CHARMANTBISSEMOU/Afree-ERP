<?php

declare(strict_types=1);

namespace Afree\Partners\Tests\Contract;

use Afree\Partners\Contracts\Dto\NewCustomerData;
use Afree\Partners\Contracts\Services\CustomerCommand;
use Afree\Partners\Contracts\Services\CustomerQuery;
use Afree\Partners\Contracts\Services\PartnerSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

/**
 * Tâche E5 : joue les mêmes scénarios du contrat sur les services Eloquent et la transaction réelle.
 *
 * Concepts POO : hérite de `TestCase`, réutilise `CustomerContractScenarios` et `RefreshDatabase` comme traits;
 * les interfaces sont résolues depuis le conteneur Laravel.
 */
final class RealCustomerContractTest extends TestCase
{
    use CustomerContractScenarios;
    use RefreshDatabase;

    private function command(): CustomerCommand
    {
        return $this->app->make(CustomerCommand::class);
    }

    private function query(): CustomerQuery
    {
        return $this->app->make(CustomerQuery::class);
    }

    private function search(): PartnerSearch
    {
        return $this->app->make(PartnerSearch::class);
    }

    public function test_nothing_remains_when_the_caller_rolls_back(): void
    {
        $emitted = 0;
        Event::listen('Afree\\Partners\\Contracts\\Events\\*', function () use (&$emitted): void {
            $emitted++;
        });

        try {
            DB::transaction(function (): void {
                $this->command()->create((string) Str::uuid(), new NewCustomerData(name: 'Acacias', actorUserId: 1, requestId: 'annulee'));
                throw new RuntimeException('échec chez l\'appelant');
            });
        } catch (RuntimeException) {
        }

        $this->assertSame(0, $emitted);
        $this->assertDatabaseCount('partners_partners', 0);
    }
}
