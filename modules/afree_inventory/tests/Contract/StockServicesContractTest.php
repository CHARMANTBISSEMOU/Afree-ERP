<?php

declare(strict_types=1);

namespace Afree\Inventory\Tests\Contract;

use Afree\Inventory\Contracts\Dto\CommitReservationRequest;
use Afree\Inventory\Contracts\Dto\ReceiveStockRequest;
use Afree\Inventory\Contracts\Dto\ReleaseReservationRequest;
use Afree\Inventory\Contracts\Dto\ReserveStockRequest;
use Afree\Inventory\Contracts\Dto\StockMovementResult;
use Afree\Inventory\Contracts\Dto\StockReservationResult;
use Afree\Inventory\Contracts\Services\StockReceiver;
use Afree\Inventory\Contracts\Services\StockReservationGateway;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Contrat public des services de Stocks utilisés par Ventes et Achats
 * (cahier des charges, section 5) : StockReservationGateway (reserve, release, commit)
 * et StockReceiver (receive). Chaque opération reçoit un DTO et retourne un DTO.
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

    /** @return array<string, array{0: class-string, 1: string, 2: class-string, 3: class-string}> */
    public static function operations(): array
    {
        return [
            'reserve' => [StockReservationGateway::class, 'reserve', ReserveStockRequest::class, StockReservationResult::class],
            'release' => [StockReservationGateway::class, 'release', ReleaseReservationRequest::class, StockReservationResult::class],
            'commit' => [StockReservationGateway::class, 'commit', CommitReservationRequest::class, StockMovementResult::class],
            'receive' => [StockReceiver::class, 'receive', ReceiveStockRequest::class, StockMovementResult::class],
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

    /**
     * @param class-string $interface
     * @param class-string $request
     * @param class-string $result
     */
    #[DataProvider('operations')]
    public function test_operation_takes_one_dto_and_returns_a_dto(string $interface, string $method, string $request, string $result): void
    {
        $reflection = new ReflectionMethod($interface, $method);
        $parameters = $reflection->getParameters();

        self::assertCount(1, $parameters);
        self::assertSame($request, (string) $parameters[0]->getType());
        self::assertSame($result, (string) $reflection->getReturnType());
    }
}
