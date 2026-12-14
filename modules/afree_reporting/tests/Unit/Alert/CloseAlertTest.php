<?php

declare(strict_types=1);

namespace Afree\Reporting\Tests\Unit\Alert;

use Afree\Reporting\Application\Alert\CloseAlert;
use Afree\Reporting\Application\Alert\RaiseAlert;
use Afree\Reporting\Domain\Alert\AlertCandidate;
use Afree\Reporting\Tests\Support\InMemoryAlertRepository;
use PHPUnit\Framework\TestCase;

final class CloseAlertTest extends TestCase
{
    private const ORG = '11111111-1111-1111-1111-111111111111';

    private function candidate(): AlertCandidate
    {
        return new AlertCandidate('low_stock', self::ORG, 'prd-1', 'Stock bas : cahiers');
    }

    public function test_alert_can_be_raised_again_after_it_is_closed(): void
    {
        $repo = new InMemoryAlertRepository();
        $raise = new RaiseAlert($repo);
        $close = new CloseAlert($repo);

        $this->assertTrue($raise->handle($this->candidate()));
        $this->assertFalse($raise->handle($this->candidate())); // même rupture : pas de doublon
        $this->assertTrue($close->handle(self::ORG, 'low_stock', 'prd-1'));
        $this->assertTrue($raise->handle($this->candidate())); // nouvelle rupture
        $this->assertCount(1, $repo->stored);
        $this->assertCount(1, $repo->closed);
    }

    public function test_closing_when_no_alert_is_active_returns_false(): void
    {
        $close = new CloseAlert(new InMemoryAlertRepository());

        $this->assertFalse($close->handle(self::ORG, 'low_stock', 'prd-1'));
    }
}