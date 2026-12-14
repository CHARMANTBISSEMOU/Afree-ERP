<?php

declare(strict_types=1);

namespace Afree\Inventory\Tests\Contract;

use Afree\Inventory\Contracts\Dto\ReceiveStockRequest;
use Afree\Inventory\Contracts\Dto\StockMovementResult;
use Afree\Inventory\Contracts\Dto\StockReservation;
use Afree\Inventory\Contracts\Services\StockReceiver;
use Afree\Inventory\Contracts\Services\StockReservationGateway;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Contrat public des services de Stocks utilises par Ventes et Achats (cahier des
 * charges, section 5) : StockReservationGateway (reserve, release, commit) et
 * StockReceiver (receive). Chaque operation porte l'entreprise et retourne un DTO.
 */
final class StockServicesContractTest extends TestCase
{
    /** @return array<string, array{0: class-string, 1: list<string>}> */
    public static function interfaces(): array
    {
        return [
            'StockReservationGateway' => [StockReservationGateway::class, ['commit', 'release', 'reserve']],
            'StockReceiver' => [StockReceiver::class, ['receive']],
        ];
    }

    /** @return array<string, array{0: string}> */
    public static function reservationOperations(): array
    {
        return [
            'reserve' => ['reserve'],
            'release' => ['release'],
            'commit' => ['commit'],
        ];
    }

    /** @param class-string $interface */
    #[DataProvider('interfaces')]
    public function test_contract_is_an_interface(string $interface): void
    {
        self::assertTrue(interface_exists($interface));
    }

    /**
     * @param class-string $interface
     * @param list<string> $methods
     */
    #[DataProvider('interfaces')]
    public function test_contract_exposes_exactly_the_documented_operations(string $interface, array $methods): void
    {
        $names = array_map(
            static fn (ReflectionMethod $method) => $method->getName(),
            (new ReflectionClass($interface))->getMethods(),
        );
        sort($names);

        self::assertSame($methods, $names);
    }

    /** @param class-string $interface */
    #[DataProvider('interfaces')]
    public function test_operations_never_expose_eloquent_models(string $interface): void
    {
        foreach ((new ReflectionClass($interface))->getMethods() as $method) {
            $types = [(string) $method->getReturnType()];
            foreach ($method->getParameters() as $parameter) {
                $types[] = (string) $parameter->getType();
            }

            foreach ($types as $type) {
                self::assertFalse(
                    str_contains($type, 'Illuminate\\Database\\Eloquent'),
                    $interface.'::'.$method->getName(),
                );
            }
        }
    }

    #[DataProvider('reservationOperations')]
    public function test_reservation_operation_starts_with_the_organization_and_returns_a_reservation_dto(string $method): void
    {
        $reflection = new ReflectionMethod(StockReservationGateway::class, $method);
        $parameters = $reflection->getParameters();

        self::assertSame('organizationId', $parameters[0]->getName());
        self::assertSame('string', (string) $parameters[0]->getType());
        self::assertSame(StockReservation::class, (string) $reflection->getReturnType());
    }

    #[DataProvider('reservationOperations')]
    public function test_reservation_operation_requires_an_idempotency_key(string $method): void
    {
        $names = array_map(
            static fn ($parameter) => $parameter->getName(),
            (new ReflectionMethod(StockReservationGateway::class, $method))->getParameters(),
        );

        self::assertContains('idempotencyKey', $names);
    }

    public function test_receive_takes_one_request_dto_and_returns_a_movement_dto(): void
    {
        $reflection = new ReflectionMethod(StockReceiver::class, 'receive');
        $parameters = $reflection->getParameters();

        self::assertCount(1, $parameters);
        self::assertSame(ReceiveStockRequest::class, (string) $parameters[0]->getType());
        self::assertSame(StockMovementResult::class, (string) $reflection->getReturnType());
    }
}
