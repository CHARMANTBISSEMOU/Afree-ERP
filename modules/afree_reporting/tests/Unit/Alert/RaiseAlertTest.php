<?php

declare(strict_types=1);

namespace Afree\Reporting\Tests\Unit\Alert;

use Afree\Reporting\Application\Alert\RaiseAlert;
use Afree\Reporting\Domain\Alert\LowStockRule;
use Afree\Reporting\Tests\Support\InMemoryAlertRepository;
use Tests\TestCase;

final class RaiseAlertTest extends TestCase
{
    public function test_same_event_received_twice_creates_one_alert(): void
    {
        $repo = new InMemoryAlertRepository();
        $raise = new RaiseAlert($repo);
        $rule = new LowStockRule();

        $first = $raise->handle($rule->evaluate('org-1', 'prd-1', 'Ramettes A4', '3.000', '10.000'));
        $second = $raise->handle($rule->evaluate('org-1', 'prd-1', 'Ramettes A4', '3.000', '10.000'));

        $this->assertTrue($first);
        $this->assertFalse($second);
        $this->assertCount(1, $repo->stored);
    }

    public function test_nothing_is_created_when_rule_returns_null(): void
    {
        $repo = new InMemoryAlertRepository();

        $created = (new RaiseAlert($repo))->handle((new LowStockRule())->evaluate('org-1', 'prd-1', 'Ramettes A4', '50.000', '10.000'));

        $this->assertFalse($created);
        $this->assertCount(0, $repo->stored);
    }

    public function test_two_organizations_do_not_share_alerts(): void
    {
        $repo = new InMemoryAlertRepository();
        $raise = new RaiseAlert($repo);
        $rule = new LowStockRule();

        $this->assertTrue($raise->handle($rule->evaluate('org-1', 'prd-1', 'Ramettes A4', '3.000', '10.000')));
        $this->assertTrue($raise->handle($rule->evaluate('org-2', 'prd-1', 'Ramettes A4', '3.000', '10.000')));
        $this->assertCount(2, $repo->stored);
    }
}
