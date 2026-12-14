<?php
declare(strict_types=1);

namespace Afree\Sales\Tests\Unit;

use Afree\Sales\Domain\Order\OrderStateMachine;
use Afree\Sales\Domain\Order\OrderStatus;
use DomainException;
use PHPUnit\Framework\TestCase;

final class OrderStateMachineTest extends TestCase
{
    public function testDraftCanBeValidated(): void
    {
        $this->assertSame(
            OrderStatus::Validated,
            OrderStateMachine::transition(OrderStatus::Draft, OrderStatus::Validated)
        );
    }

    public function testRepeatedValidationIsNoOp(): void
    {
        $this->assertNull(
            OrderStateMachine::transition(OrderStatus::Validated, OrderStatus::Validated)
        );
    }

    public function testRepeatedCancellationIsNoOp(): void
    {
        $this->assertNull(
            OrderStateMachine::transition(OrderStatus::Cancelled, OrderStatus::Cancelled)
        );
    }

    public function testSuccessiveDeliveriesStayPartiallyDelivered(): void
    {
        $this->assertSame(
            OrderStatus::PartiallyDelivered,
            OrderStateMachine::transition(OrderStatus::PartiallyDelivered, OrderStatus::PartiallyDelivered)
        );
    }

    public function testPartiallyDeliveredCanBeCancelled(): void
    {
        $this->assertTrue(OrderStateMachine::canCancel(OrderStatus::PartiallyDelivered));
    }

    public function testDeliveredCannotBeCancelled(): void
    {
        $this->assertFalse(OrderStateMachine::canCancel(OrderStatus::Delivered));
    }

    public function testDraftCannotJumpToDelivered(): void
    {
        $this->expectException(DomainException::class);
        OrderStateMachine::transition(OrderStatus::Draft, OrderStatus::Delivered);
    }

    public function testCancelledCannotBeValidated(): void
    {
        $this->expectException(DomainException::class);
        OrderStateMachine::transition(OrderStatus::Cancelled, OrderStatus::Validated);
    }

    public function testFinalStatesHaveNoNext(): void
    {
        $this->assertTrue(OrderStatus::Delivered->isFinal());
        $this->assertTrue(OrderStatus::Cancelled->isFinal());
        $this->assertFalse(OrderStatus::Draft->isFinal());
    }

    public function testOnlyDraftIsUnlocked(): void
    {
        $this->assertFalse(OrderStatus::Draft->isLocked());
        $this->assertTrue(OrderStatus::Validated->isLocked());
    }
}
