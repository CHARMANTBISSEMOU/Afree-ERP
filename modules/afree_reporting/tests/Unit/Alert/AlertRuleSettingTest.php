<?php

declare(strict_types=1);

namespace Afree\Reporting\Tests\Unit\Alert;

use Afree\Reporting\Domain\Alert\AlertRuleSetting;
use InvalidArgumentException;
use Tests\TestCase;

final class AlertRuleSettingTest extends TestCase
{
    public function test_default_low_stock_setting(): void
    {
        $setting = AlertRuleSetting::defaultFor('org-1', 'low_stock');

        $this->assertSame('10.000', $setting->threshold);
        $this->assertSame(0, $setting->graceDays);
        $this->assertTrue($setting->isActive);
    }

    public function test_default_overdue_setting_has_no_threshold(): void
    {
        $setting = AlertRuleSetting::defaultFor('org-1', 'overdue_invoice');

        $this->assertNull($setting->threshold);
        $this->assertSame(0, $setting->graceDays);
    }

    public function test_threshold_is_normalized_to_three_decimals(): void
    {
        $this->assertSame('7.500', AlertRuleSetting::of('org-1', 'low_stock', '7.5', 0, true)->threshold);
    }

    public function test_overdue_setting_ignores_a_threshold(): void
    {
        $this->assertNull(AlertRuleSetting::of('org-1', 'overdue_invoice', '5', 2, true)->threshold);
    }

    public function test_negative_threshold_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        AlertRuleSetting::of('org-1', 'low_stock', '-1', 0, true);
    }

    public function test_low_stock_requires_a_threshold(): void
    {
        $this->expectException(InvalidArgumentException::class);
        AlertRuleSetting::of('org-1', 'low_stock', null, 0, true);
    }

    public function test_unknown_rule_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        AlertRuleSetting::of('org-1', 'unknown_rule', null, 0, true);
    }

    public function test_grace_days_must_be_between_0_and_365(): void
    {
        $this->assertSame(365, AlertRuleSetting::of('org-1', 'overdue_invoice', null, 365, true)->graceDays);

        $this->expectException(InvalidArgumentException::class);
        AlertRuleSetting::of('org-1', 'overdue_invoice', null, 366, true);
    }
}
