<?php

declare(strict_types=1);

namespace Afree\Reporting\Tests\Unit\Alert;

use Afree\Reporting\Application\Alert\EvaluateLowStock;
use Afree\Reporting\Application\Alert\EvaluateOverdueInvoice;
use Afree\Reporting\Domain\Alert\AlertRuleSetting;
use Afree\Reporting\Tests\Support\InMemoryAlertRepository;
use Afree\Reporting\Tests\Support\InMemoryAlertRuleSettingRepository;
use DateTimeImmutable;
use Tests\TestCase;

final class EvaluateAlertsTest extends TestCase
{
    private InMemoryAlertRepository $alerts;

    private InMemoryAlertRuleSettingRepository $settings;

    protected function setUp(): void
    {
        parent::setUp();
        $this->alerts = new InMemoryAlertRepository();
        $this->settings = new InMemoryAlertRuleSettingRepository();
    }

    private function lowStock(): EvaluateLowStock
    {
        return new EvaluateLowStock($this->settings, $this->alerts);
    }

    private function overdue(): EvaluateOverdueInvoice
    {
        return new EvaluateOverdueInvoice($this->settings, $this->alerts);
    }

    public function test_default_threshold_is_used_when_nothing_is_configured(): void
    {
        $this->assertTrue($this->lowStock()->handle('org-1', 'prd-1', 'Ramettes A4', '3.000'));
        $this->assertFalse($this->lowStock()->handle('org-1', 'prd-2', 'Stylos', '10.000'));
        $this->assertCount(1, $this->alerts->listActive('org-1'));
    }

    public function test_configured_threshold_replaces_the_default(): void
    {
        $this->settings->save(AlertRuleSetting::of('org-1', 'low_stock', '2', 0, true));

        $this->assertFalse($this->lowStock()->handle('org-1', 'prd-1', 'Ramettes A4', '3.000'));
        $this->assertTrue($this->lowStock()->handle('org-1', 'prd-1', 'Ramettes A4', '1.000'));
    }

    public function test_disabled_rule_creates_nothing(): void
    {
        $this->settings->save(AlertRuleSetting::of('org-1', 'low_stock', '10', 0, false));

        $this->assertFalse($this->lowStock()->handle('org-1', 'prd-1', 'Ramettes A4', '1.000'));
        $this->assertCount(0, $this->alerts->listActive('org-1'));
    }

    public function test_same_stock_event_twice_creates_one_alert(): void
    {
        $this->assertTrue($this->lowStock()->handle('org-1', 'prd-1', 'Ramettes A4', '3.000'));
        $this->assertFalse($this->lowStock()->handle('org-1', 'prd-1', 'Ramettes A4', '3.000'));
        $this->assertCount(1, $this->alerts->listActive('org-1'));
    }

    public function test_settings_of_one_organization_do_not_affect_another(): void
    {
        $this->settings->save(AlertRuleSetting::of('org-1', 'low_stock', '1', 0, true));

        $this->assertFalse($this->lowStock()->handle('org-1', 'prd-1', 'Ramettes A4', '3.000'));
        $this->assertTrue($this->lowStock()->handle('org-2', 'prd-1', 'Ramettes A4', '3.000'));
    }

    public function test_overdue_invoice_without_grace_period(): void
    {
        $created = $this->overdue()->handle(
            'org-1', 'inv-1', 'FAC-2026-0001',
            new DateTimeImmutable('2026-12-10'), '178.88', new DateTimeImmutable('2026-12-11'),
        );

        $this->assertTrue($created);
    }

    public function test_configured_grace_period_delays_the_alert(): void
    {
        $this->settings->save(AlertRuleSetting::of('org-1', 'overdue_invoice', null, 3, true));
        $due = new DateTimeImmutable('2026-12-10');

        $this->assertFalse($this->overdue()->handle('org-1', 'inv-1', 'FAC-2026-0001', $due, '50.00', new DateTimeImmutable('2026-12-13')));
        $this->assertTrue($this->overdue()->handle('org-1', 'inv-1', 'FAC-2026-0001', $due, '50.00', new DateTimeImmutable('2026-12-14')));
    }

    public function test_paid_invoice_creates_nothing(): void
    {
        $this->assertFalse($this->overdue()->handle(
            'org-1', 'inv-1', 'FAC-2026-0001',
            new DateTimeImmutable('2026-12-01'), '0.00', new DateTimeImmutable('2026-12-13'),
        ));
    }
}
