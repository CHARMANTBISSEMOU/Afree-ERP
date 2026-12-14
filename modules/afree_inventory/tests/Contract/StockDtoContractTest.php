<?php

declare(strict_types=1);

namespace Afree\Inventory\Tests\Contract;

use Afree\Inventory\Contracts\Dto\ReceiveStockRequest;
use Afree\Inventory\Contracts\Dto\StockMovementResult;
use Afree\Inventory\Contracts\Dto\StockReservation;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Contrat public des DTO de Stocks (cahier des charges, section 5) : les services
 * retournent des DTO et jamais des modeles Eloquent. Les quantites sont des chaines
 * decimales exactes. Pour les DTO ecrits dans les autres branches, le test verifie
 * les champs indispensables sans figer le reste.
 */
final class StockDtoContractTest extends TestCase
{
    /** @return array<string, array{0: class-string, 1: array<string, string>}> */
    public static function dtos(): array
    {
        return [
            'StockReservation' => [StockReservation::class, [
                'id' => 'string',
                'productId' => 'string',
                'warehouseId' => 'string',
                'quantity' => 'string',
                'sourceReference' => 'string',
                'status' => 'string',
                'createdAt' => DateTimeImmutable::class,
                'updatedAt' => DateTimeImmutable::class,
            ]],
            'ReceiveStockRequest' => [ReceiveStockRequest::class, self::receiveStockRequestFields()],
            'StockMovementResult' => [StockMovementResult::class, self::stockMovementResultFields()],
        ];
    }

    /** @return array<string, array{0: class-string, 1: array<string, string>}> */
    public static function ownedDtos(): array
    {
        return [
            'ReceiveStockRequest' => [ReceiveStockRequest::class, self::receiveStockRequestFields()],
            'StockMovementResult' => [StockMovementResult::class, self::stockMovementResultFields()],
        ];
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
     * @param array<string, string> $fields
     */
    #[DataProvider('dtos')]
    public function test_dto_contains_the_required_fields_with_their_types(string $class, array $fields): void
    {
        $types = self::constructorTypes($class);

        foreach ($fields as $field => $type) {
            self::assertArrayHasKey($field, $types, $class);
            self::assertSame($type, $types[$field], $class.'::'.$field);
        }
    }

    /** @param class-string $class */
    #[DataProvider('dtos')]
    public function test_dto_quantity_is_an_exact_decimal_string(string $class): void
    {
        self::assertSame('string', self::constructorTypes($class)['quantity']);
    }

    /** @param class-string $class */
    #[DataProvider('dtos')]
    public function test_dto_never_exposes_an_eloquent_model(string $class): void
    {
        foreach (self::constructorTypes($class) as $field => $type) {
            self::assertFalse(str_contains($type, 'Illuminate\\Database\\Eloquent'), $field);
        }
    }

    /** @param class-string $class */
    #[DataProvider('dtos')]
    public function test_dto_exposes_only_public_readonly_typed_properties(string $class): void
    {
        foreach ((new ReflectionClass($class))->getProperties() as $property) {
            self::assertTrue($property->isPublic(), $property->getName());
            self::assertTrue($property->isReadOnly(), $property->getName());
            self::assertTrue($property->hasType(), $property->getName());
        }
    }

    /**
     * @param class-string $class
     * @param array<string, string> $fields
     */
    #[DataProvider('ownedDtos')]
    public function test_owned_dto_exposes_exactly_the_documented_fields(string $class, array $fields): void
    {
        self::assertSame($fields, self::constructorTypes($class));
    }

    /**
     * @param class-string $class
     * @param array<string, string> $fields
     */
    #[DataProvider('ownedDtos')]
    public function test_owned_dto_carries_the_values_it_was_built_with(string $class, array $fields): void
    {
        $arguments = [];
        foreach ($fields as $field => $type) {
            $arguments[$field] = $field === 'quantity' ? '4.000' : 'valeur-'.$field;
        }

        $dto = new $class(...$arguments);

        foreach ($arguments as $field => $value) {
            self::assertSame($value, $dto->{$field}, $field);
        }
    }

    /** @return array<string, string> */
    private static function receiveStockRequestFields(): array
    {
        return [
            'organizationId' => 'string',
            'productId' => 'string',
            'warehouseId' => 'string',
            'quantity' => 'string',
            'sourceReference' => 'string',
            'idempotencyKey' => 'string',
        ];
    }

    /** @return array<string, string> */
    private static function stockMovementResultFields(): array
    {
        return [
            'organizationId' => 'string',
            'movementId' => 'string',
            'productId' => 'string',
            'warehouseId' => 'string',
            'type' => 'string',
            'quantity' => 'string',
            'sourceReference' => 'string',
        ];
    }

    /**
     * @param class-string $class
     * @return array<string, string>
     */
    private static function constructorTypes(string $class): array
    {
        $types = [];
        foreach ((new ReflectionClass($class))->getConstructor()?->getParameters() ?? [] as $parameter) {
            $types[$parameter->getName()] = (string) $parameter->getType();
        }

        return $types;
    }
}
