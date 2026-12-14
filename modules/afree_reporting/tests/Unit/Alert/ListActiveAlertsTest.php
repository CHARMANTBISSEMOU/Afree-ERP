<?php

declare(strict_types=1);

namespace Afree\Reporting\Tests\Unit\Alert;

use Afree\Reporting\Application\Alert\CloseAlert;
use Afree\Reporting\Application\Alert\ListActiveAlerts;
use Afree\Reporting\Application\Alert\RaiseAlert;
use Afree\Reporting\Domain\Alert\AlertCandidate;
use Afree\Reporting\Tests\Support\InMemoryAlertRepository;
use PHPUnit\Framework\TestCase;

final class ListActiveAlertsTest extends TestCase
{
    private const ORG = '11111111-1111-1111-1111-111111111111';

    public function test_closed_alerts_are_not_listed(): void
    {
        $repo = new InMemoryAlertRepository();
        $raise = new RaiseAlert($repo);
        $raise->handle(new AlertCandidate('low_stock', self::ORG, 'prd-1', 'Stock bas : cahiers'));
        $raise->handle(new AlertCandidate('low_stock', self::ORG, 'prd-2', 'Stock bas : stylos'));
        (new CloseAlert($repo))->handle(self::ORG, 'low_stock', 'prd-1');

        $alerts = (new ListActiveAlerts($repo))->handle(self::ORG);

        $this->assertCount(1, $alerts);
        $this->assertSame('prd-2', $alerts[0]->sourceId);
    }

    public function test_listing_without_any_alert_returns_an_empty_list(): void
    {
        $alerts = (new ListActiveAlerts(new InMemoryAlertRepository()))->handle(self::ORG);

        $this->assertSame([], $alerts);
    }
}