<?php

declare(strict_types=1);

namespace Afree\Purchase\Tests\Unit;

use Afree\Purchase\Domain\PurchaseDomainException;
use Afree\Purchase\Domain\PurchaseOrderStateMachine;
use Afree\Purchase\Domain\PurchaseOrderStatus;
use PHPUnit\Framework\TestCase;

final class PurchaseOrderStateMachineTest extends TestCase
{
    public function test_allowed_lifecycle_transitions_succeed(): void
    {
        $this->assertSame(
            PurchaseOrderStatus::Submitted,
            PurchaseOrderStateMachine::transition(PurchaseOrderStatus::Draft, PurchaseOrderStatus::Submitted)
        );
        $this->assertSame(
            PurchaseOrderStatus::PendingApproval,
            PurchaseOrderStateMachine::transition(PurchaseOrderStatus::Submitted, PurchaseOrderStatus::PendingApproval)
        );
        $this->assertSame(
            PurchaseOrderStatus::Open,
            PurchaseOrderStateMachine::transition(PurchaseOrderStatus::Submitted, PurchaseOrderStatus::Open)
        );
        $this->assertSame(
            PurchaseOrderStatus::Open,
            PurchaseOrderStateMachine::transition(PurchaseOrderStatus::PendingApproval, PurchaseOrderStatus::Open)
        );
        $this->assertSame(
            PurchaseOrderStatus::PartiallyReceived,
            PurchaseOrderStateMachine::transition(PurchaseOrderStatus::Open, PurchaseOrderStatus::PartiallyReceived)
        );
        $this->assertSame(
            PurchaseOrderStatus::PartiallyReceived,
            PurchaseOrderStateMachine::transition(PurchaseOrderStatus::PartiallyReceived, PurchaseOrderStatus::PartiallyReceived)
        );
        $this->assertSame(
            PurchaseOrderStatus::Received,
            PurchaseOrderStateMachine::transition(PurchaseOrderStatus::PartiallyReceived, PurchaseOrderStatus::Received)
        );
        $this->assertSame(
            PurchaseOrderStatus::Received,
            PurchaseOrderStateMachine::transition(PurchaseOrderStatus::Open, PurchaseOrderStatus::Received)
        );
    }

    public function test_cancellable_and_final_states_are_enforced(): void
    {
        $this->assertTrue(PurchaseOrderStateMachine::canCancel(PurchaseOrderStatus::Draft));
        $this->assertTrue(PurchaseOrderStateMachine::canCancel(PurchaseOrderStatus::Submitted));
        $this->assertTrue(PurchaseOrderStateMachine::canCancel(PurchaseOrderStatus::PendingApproval));
        $this->assertTrue(PurchaseOrderStateMachine::canCancel(PurchaseOrderStatus::Open));
        $this->assertTrue(PurchaseOrderStateMachine::canCancel(PurchaseOrderStatus::PartiallyReceived));
        $this->assertFalse(PurchaseOrderStateMachine::canCancel(PurchaseOrderStatus::Received));
        $this->assertFalse(PurchaseOrderStateMachine::canCancel(PurchaseOrderStatus::Cancelled));

        $this->assertTrue(PurchaseOrderStatus::Received->isFinal());
        $this->assertTrue(PurchaseOrderStatus::Cancelled->isFinal());
        $this->assertFalse(PurchaseOrderStatus::Open->isFinal());
    }

    public function test_receivable_states_only_allow_open_and_partially_received(): void
    {
        $this->assertFalse(PurchaseOrderStateMachine::canReceive(PurchaseOrderStatus::Draft));
        $this->assertFalse(PurchaseOrderStateMachine::canReceive(PurchaseOrderStatus::Submitted));
        $this->assertFalse(PurchaseOrderStateMachine::canReceive(PurchaseOrderStatus::PendingApproval));
        $this->assertTrue(PurchaseOrderStateMachine::canReceive(PurchaseOrderStatus::Open));
        $this->assertTrue(PurchaseOrderStateMachine::canReceive(PurchaseOrderStatus::PartiallyReceived));
        $this->assertFalse(PurchaseOrderStateMachine::canReceive(PurchaseOrderStatus::Received));
        $this->assertFalse(PurchaseOrderStateMachine::canReceive(PurchaseOrderStatus::Cancelled));
    }

    public function test_draft_cannot_jump_directly_to_open_or_received(): void
    {
        $this->expectException(PurchaseDomainException::class);
        PurchaseOrderStateMachine::transition(PurchaseOrderStatus::Draft, PurchaseOrderStatus::Open);
    }

    public function test_received_order_cannot_be_cancelled(): void
    {
        $this->expectException(PurchaseDomainException::class);
        PurchaseOrderStateMachine::transition(PurchaseOrderStatus::Received, PurchaseOrderStatus::Cancelled);
    }

    public function test_cancelled_order_cannot_be_reopened(): void
    {
        $this->expectException(PurchaseDomainException::class);
        PurchaseOrderStateMachine::transition(PurchaseOrderStatus::Cancelled, PurchaseOrderStatus::Open);
    }
}
