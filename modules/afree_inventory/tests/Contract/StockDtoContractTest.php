<?php

declare(strict_types=1);

namespace Afree\Inventory\Tests\Contract;

use Afree\Inventory\Contracts\Dto\CommitReservationRequest;
use Afree\Inventory\Contracts\Dto\ReceiveStockRequest;
use Afree\Inventory\Contracts\Dto\ReleaseReservationRequest;
use Afree\Inventory\Contracts\Dto\ReserveStockRequest;
use Afree\Inventory\Contracts\Dto\StockMovementResult;
use Afree\Inventory\Contracts\Dto\StockReservationResult;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Contrat public des DTO d'entrée et de sortie des services de Stocks
 * (cahier des charges, sections 4 et 5) : les contrats retournent des DTO immuables,
 * jamais de modèles Eloquent, et les quantités sont des chaînes décimales exactes.
 */
final class StockDtoContractTest extends TestCase
{
    /** @return array<string, array{0: class-string, 1: list<string>}> */
    public static function dtos(): array
    {
        $stockRequest = ['organizationId', 'productId', 'warehouseId', 'quantity', 'sourceReference', 'idempotencyKey'];
        $reservationRequest = ['organizationId', 'reservationId', 'idempotencyKey'];

        return [
            'ReserveStockRequest' => [ReserveStockRequest::class, $stockRequest],
            'ReleaseReservationRequest' => [ReleaseReservationRequest::class, $reservationRequest],
            'CommitReservationRequest' => [CommitReservationRequest::class, $reservationRequest],
            'ReceiveStockRequest' => [ReceiveStockRequest::class, $stockRequest],
            'StockReservationResult' => [
                StockReservationResult::class,
                ['organizationId', 'reservationId', 'productId', 'warehouseId', 'quantity', 'sourceReference', 'status'],
            ],
            'StockMovementResult' => [
                StockMovementResult::class,
                ['organizationId', 'movementId', 'productId', 'warehouseId', 'type', 'quantity', 'sourceReference'],
            ],
        ];
    }

    /** @return array<string, array{0: class-string, 1: list<string>}> */
    public static function requests(): array
    {
        return array_intersect_key(self::dtos(), array_flip([
            'ReserveStockRequest',
            'ReleaseReservationRequest',
            'CommitReservationRequest',
            'ReceiveStockRequest',
        ]));
    }

    /** @param class-string $class */
    #[DataProvider('dtos')]
    public function test_dto_is_a_final_readonly_class(string $class): void
    {
        $reflection = new ReflectionClass($class);

        self::assertTrue($reflection->isFinal());
        self::assertTrue($reflection->isReadOnly());
    }

    /**
     * @param class-string $class
     * @param list<string> $fields
     */
    #[DataProvider('dtos')]
    public function test_dto_constructor_exposes_exactly_the_documented_fields(string $class, array $fields): void
    {
        $parameters = (new ReflectionClass($class))->getConstructor()?->getParameters() ?? [];

        self::assertSame($fields, array_map(static fn ($p) => $p->getName(), $parameters));
        foreach ($parameters as $parameter) {
            self::assertSame('string', (string) $parameter->getType(), $parameter->getName());
        }
    }

    /** @param class-string $class */
    #[DataProvider('dtos')]
    public function test_dto_properties_are_public_and_readonly(string $class): void
    {
        foreach ((new ReflectionClass($class))->getProperties() as $property) {
            self::assertTrue($property->isPublic(), $property->getName());
            self::assertTrue($property->isReadOnly(), $property->getName());
        }
    }

    /**
     * @param class-string $class
     * @param list<string> $fields
     */
    #[DataProvider('dtos')]
    public function test_dto_carries_the_values_it_was_built_with(string $class, array $fields): void
    {
        $arguments = [];
        foreach ($fields as $field) {
            $arguments[$field] = $field === 'quantity' ? '4.000' : 'valeur-'.$field;
        }

        $dto = new $class(...$arguments);

        foreach ($arguments as $field => $value) {
            self::assertSame($value, $dto->{$field}, $field);
        }
    }

    /** @param class-string $class */
    #[DataProvider('dtos')]
    public function test_dto_is_a_plain_object_and_not_an_eloquent_model(string $class): void
    {
        self::assertFalse(get_parent_class($class));
    }

    /**
     * @param class-string $class
     * @param list<string> $fields
     */
    #[DataProvider('requests')]
    public function test_every_request_carries_an_idempotency_key(string $class, array $fields): void
    {
        self::assertContains('idempotencyKey', $fields);
        self::assertTrue((new ReflectionClass($class))->hasProperty('idempotencyKey'));
    }
}
