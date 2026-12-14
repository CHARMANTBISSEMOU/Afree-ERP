<?php

declare(strict_types=1);

namespace Afree\Reporting\Tests\Feature\Alert;

use Afree\Reporting\Domain\Alert\AlertRuleSetting;
use Afree\Reporting\Infrastructure\Alert\DatabaseAlertRuleSettingRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class DatabaseAlertRuleSettingRepositoryTest extends TestCase
{
    use RefreshDatabase;

    private const ORG = '11111111-1111-1111-1111-111111111111';

    private const OTHER_ORG = '22222222-2222-2222-2222-222222222222';

    public function test_nothing_is_found_before_a_setting_is_saved(): void
    {
        $this->assertNull((new DatabaseAlertRuleSettingRepository())->find(self::ORG, 'low_stock'));
    }

    public function test_saved_setting_is_read_back(): void
    {
        $repo = new DatabaseAlertRuleSettingRepository();
        $repo->save(AlertRuleSetting::of(self::ORG, 'low_stock', '12.5', 0, true));

        $found = $repo->find(self::ORG, 'low_stock');

        $this->assertNotNull($found);
        $this->assertSame('12.500', $found->threshold);
        $this->assertTrue($found->isActive);
    }

    public function test_saving_again_updates_instead_of_duplicating(): void
    {
        $repo = new DatabaseAlertRuleSettingRepository();
        $repo->save(AlertRuleSetting::of(self::ORG, 'overdue_invoice', null, 2, true));
        $repo->save(AlertRuleSetting::of(self::ORG, 'overdue_invoice', null, 7, false));

        $this->assertSame(1, DB::table('reporting_alert_rules')->count());
        $found = $repo->find(self::ORG, 'overdue_invoice');
        $this->assertSame(7, $found->graceDays);
        $this->assertFalse($found->isActive);
    }

    public function test_settings_are_listed_per_organization(): void
    {
        $repo = new DatabaseAlertRuleSettingRepository();
        $repo->save(AlertRuleSetting::of(self::ORG, 'overdue_invoice', null, 2, true));
        $repo->save(AlertRuleSetting::of(self::ORG, 'low_stock', '5', 0, true));
        $repo->save(AlertRuleSetting::of(self::OTHER_ORG, 'low_stock', '9', 0, true));

        $codes = array_map(static fn (AlertRuleSetting $s): string => $s->code, $repo->allFor(self::ORG));

        $this->assertSame(['low_stock', 'overdue_invoice'], $codes);
    }
}
