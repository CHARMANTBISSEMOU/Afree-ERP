<?php

declare(strict_types=1);

namespace Afree\Inventory\Tests\Contract;

use Afree\Inventory\Contracts\Events\StockLevelLow;
use Afree\Inventory\Contracts\Events\StockMovementRecorded;
use Afree\Inventory\Contracts\Events\StockReceived;
use Afree\Inventory\Contracts\Events\StockReservationReleased;
use Afree\Inventory\Contracts\Events\StockReserved;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Contrat public des événements de Stocks (cahier des charges, section 5) : publiés
 * après validation de la transaction, importables par les autres modules. Ce test
 * vérifie le minimum contractuel de chaque événement sans figer l'implémentation des
 * classes écrites dans les autres branches du groupe.
 */
final class StockEventsContractTest extends TestCase
{
    /** @return array<string, array{0: class-string}> */
    public static function events(): array
    {
        return [
            'StockReserved' => [StockReserved::class],
            'StockReservationReleased' => [StockReservationReleased::class],
            'StockMovementRecorded' => [StockMovementRecorded::class],
            'StockReceived' => [StockReceived::class],
            'StockLevelLow' => [StockLevelLow::class],
        ];
    }

    /** @param class-string $class */
    #[DataProvider('events')]
    public function test_event_is_dispatched_only_after_the_transaction_commits(string $class): void
    {
        self::assertContains(ShouldDispatchAfterCommit::class, class_implements($class));
    }

    /** @param class-string $class */
    #[DataProvider('events')]
    public function test_event_is_a_final_readonly_class(string $class): void
    {
        $reflection = new ReflectionClass($class);

        self::assertTrue($reflection->isFinal());
        self::assertTrue($reflection->isReadOnly());
    }

    /** @param class-string $class */
    #[DataProvider('events')]
    public function test_event_identifies_the_organization(string $class): void
    {
        $types = self::constructorTypes($class);

        self::assertArrayHasKey('organizationId', $types);
        self::assertSame('string', $types['organizationId']);
    }

    /** @param class-string $class */
    #[DataProvider('events')]
    public function test_event_exposes_only_public_readonly_typed_properties(string $class): void
    {
        foreach ((new ReflectionClass($class))->getProperties() as $property) {
            self::assertTrue($property->isPublic(), $property->getName());
            self::assertTrue($property->isReadOnly(), $property->getName());
            self::assertTrue($property->hasType(), $property->getName());
        }
    }

    /** @param class-string $class */
    #[DataProvider('events')]
    public function test_event_never_carries_an_eloquent_model(string $class): void
    {
        foreach (self::constructorTypes($class) as $field => $type) {
            self::assertFalse(str_contains($type, 'Illuminate\\Database\\Eloquent'), $field);
        }
    }

    /** @param class-string $class */
    #[DataProvider('events')]
    public function test_event_name_is_well_formed_when_declared(string $class): void
    {
        $reflection = new ReflectionClass($class);
        if (! $reflection->hasConstant('NAME')) {
            self::markTestIncomplete($class.' ne declare pas de constante NAME : module.json declare les evenements par leur nom.');
        }

        $name = $reflection->getConstant('NAME');

        self::assertIsString($name);
        self::assertMatchesRegularExpression('/^inventory\.[a-z_]+(\.[a-z_]+)*$/', $name);
    }

    public function test_declared_event_names_are_unique(): void
    {
        $names = [];
        foreach (self::events() as [$class]) {
            $reflection = new ReflectionClass($class);
            if ($reflection->hasConstant('NAME')) {
                $names[] = $reflection->getConstant('NAME');
            }
        }

        self::assertSame(count($names), count(array_unique($names)));
    }

    public function test_stock_received_exposes_exactly_the_documented_fields(): void
    {
        self::assertSame(
            [
                'organizationId' => 'string',
                'movementId' => 'string',
                'productId' => 'string',
                'warehouseId' => 'string',
                'quantity' => 'string',
                'sourceReference' => 'string',
            ],
            self::constructorTypes(StockReceived::class),
        );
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
