<?php
declare(strict_types=1);

namespace Afree\Sales\Tests\Unit;

use Afree\Sales\Application\OrderTransitionService;
use Afree\Sales\Contracts\Dto\OrderStatus;
use Afree\Sales\Contracts\Exceptions\SalesException;
use PHPUnit\Framework\TestCase;

final class OrderTransitionServiceTest extends TestCase
{
    public function testDraftCanBeValidated(): void
    {
        $this->assertSame(
            OrderStatus::Validated,
            OrderTransitionService::transition(OrderStatus::Draft, OrderStatus::Validated)
        );
    }

    public function testRepeatedValidationIsNoOp(): void
    {
        $this->assertNull(
            OrderTransitionService::transition(OrderStatus::Validated, OrderStatus::Validated)
        );
    }

    public function testForbiddenTransitionThrowsConflict(): void
    {
        $this->expectException(SalesException::class);
        $this->expectExceptionMessage('Transition interdite');

        OrderTransitionService::transition(OrderStatus::Draft, OrderStatus::Delivered);
    }

    public function testPartiallyDeliveredCanBeCancelled(): void
    {
        $this->assertTrue(OrderTransitionService::canCancel(OrderStatus::PartiallyDelivered));
    }

    public function testDeliveredCannotBeCancelled(): void
    {
        $this->assertFalse(OrderTransitionService::canCancel(OrderStatus::Delivered));
    }
}
