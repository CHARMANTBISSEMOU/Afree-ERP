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
 * Contrat public des événements de Stocks (cahier des charges, section 5).
 * Ces événements sont publiés après validation de la transaction ; leur forme est
 * importée par les autres modules, elle ne doit donc pas changer sans accord.
 */
final class StockEventsContractTest extends TestCase
{
    /** @return array<string, array{0: class-string, 1: string, 2: list<string>}> */
    public static function events(): array
    {
        $reservation = ['organizationId', 'reservationId', 'productId', 'warehouseId', 'quantity', 'sourceReference'];

        return [
            'StockReserved' => [StockReserved::class, 'inventory.stock.reserved', $reservation],
            'StockReservationReleased' => [StockReservationReleased::class, 'inventory.stock.reservation_released', $reservation],
            'StockReceived' => [
                StockReceived::class,
                'inventory.stock.received',
                ['organizationId', 'movementId', 'productId', 'warehouseId', 'quantity', 'sourceReference'],
            ],
            'StockMovementRecorded' => [
                StockMovementRecorded::class,
                'inventory.stock.movement_recorded',
                ['organizationId', 'movementId', 'productId', 'warehouseId', 'type', 'quantity', 'sourceReference'],
            ],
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
    public function test_event_name_is_stable_and_well_formed(string $class, string $name): void
    {
        self::assertSame($name, $class::NAME);
        self::assertMatchesRegularExpression('/^inventory\.[a-z]+\.[a-z_]+$/', $class::NAME);
    }

    /**
     * @param class-string $class
     * @param list<string> $fields
     */
    #[DataProvider('events')]
    public function test_event_constructor_exposes_exactly_the_documented_fields(string $class, string $name, array $fields): void
    {
        $parameters = (new ReflectionClass($class))->getConstructor()?->getParameters() ?? [];

        self::assertSame($fields, array_map(static fn ($p) => $p->getName(), $parameters));
        foreach ($parameters as $parameter) {
            self::assertSame('string', (string) $parameter->getType(), $parameter->getName());
        }
    }

    /** @param class-string $class */
    #[DataProvider('events')]
    public function test_event_properties_are_public_and_readonly(string $class): void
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
    #[DataProvider('events')]
    public function test_event_carries_the_values_it_was_built_with(string $class, string $name, array $fields): void
    {
        $arguments = [];
        foreach ($fields as $field) {
            $arguments[$field] = $field === 'quantity' ? '4.000' : 'valeur-'.$field;
        }

        $event = new $class(...$arguments);

        foreach ($arguments as $field => $value) {
            self::assertSame($value, $event->{$field}, $field);
        }
    }

    public function test_the_five_events_of_the_specification_have_distinct_names(): void
    {
        $names = [
            StockReserved::NAME,
            StockReservationReleased::NAME,
            StockMovementRecorded::NAME,
            StockReceived::NAME,
            StockLevelLow::NAME,
        ];

        self::assertCount(5, array_unique($names));
    }
}
