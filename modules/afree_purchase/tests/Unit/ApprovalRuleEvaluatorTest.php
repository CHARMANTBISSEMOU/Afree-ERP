<?php

declare(strict_types=1);

namespace Afree\Purchase\Tests\Unit;

use Afree\Purchase\Domain\ApprovalRuleEvaluator;
use Afree\Purchase\Domain\PurchaseDomainException;
use Afree\Purchase\Domain\PurchaseOrderStatus;
use PHPUnit\Framework\TestCase;

final class ApprovalRuleEvaluatorTest extends TestCase
{
    public function test_amount_below_threshold_requires_zero_approvals(): void
    {
        $rules = [
            ['min_amount' => '100000.00', 'max_amount' => null, 'currency' => 'XAF', 'required_approvals' => 1, 'is_active' => true],
        ];

        $result = ApprovalRuleEvaluator::evaluate('99999.99', 'XAF', $rules);

        $this->assertSame(0, $result['required_approvals']);
        $this->assertNull($result['threshold_snapshot']);
    }

    public function test_matching_rule_selects_highest_required_approvals_and_ignores_inactive_or_other_currency(): void
    {
        $rules = [
            ['min_amount' => '100000.00', 'max_amount' => '499999.99', 'currency' => 'XAF', 'required_approvals' => 1, 'is_active' => true],
            ['min_amount' => '500000.00', 'max_amount' => null, 'currency' => 'XAF', 'required_approvals' => 2, 'is_active' => true],
            ['min_amount' => '0.00', 'max_amount' => null, 'currency' => 'EUR', 'required_approvals' => 5, 'is_active' => true],
            ['min_amount' => '0.00', 'max_amount' => null, 'currency' => 'XAF', 'required_approvals' => 9, 'is_active' => false],
        ];

        $tierOne = ApprovalRuleEvaluator::evaluate('100000.00', 'XAF', $rules);
        $this->assertSame(1, $tierOne['required_approvals']);
        $this->assertSame('100000.00', $tierOne['threshold_snapshot']);

        $tierTwo = ApprovalRuleEvaluator::evaluate('500000.00', 'XAF', $rules);
        $this->assertSame(2, $tierTwo['required_approvals']);
        $this->assertSame('500000.00', $tierTwo['threshold_snapshot']);
    }

    public function test_author_cannot_approve_own_order(): void
    {
        $this->expectException(PurchaseDomainException::class);
        $this->expectExceptionMessage('propre commande');

        ApprovalRuleEvaluator::assertCanApprove(PurchaseOrderStatus::PendingApproval, 42, 42, []);
    }

    public function test_same_approver_cannot_approve_twice(): void
    {
        $this->expectException(PurchaseDomainException::class);

        ApprovalRuleEvaluator::assertCanApprove(PurchaseOrderStatus::PendingApproval, 10, 42, [42]);
    }

    public function test_non_author_can_approve_pending_order(): void
    {
        ApprovalRuleEvaluator::assertCanApprove(PurchaseOrderStatus::PendingApproval, 10, 42, []);
        $this->addToAssertionCount(1);
    }
}
