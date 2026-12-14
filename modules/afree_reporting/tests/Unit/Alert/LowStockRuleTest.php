<?php

declare(strict_types=1);

namespace Afree\Reporting\Tests\Unit\Alert;

use Afree\Reporting\Domain\Alert\LowStockRule;
use InvalidArgumentException;
use Tests\TestCase;

final class LowStockRuleTest extends TestCase
{
    public function test_alert_when_stock_is_below_threshold(): void
    {
        $alert = (new LowStockRule())->evaluate('org-1', 'prd-1', 'Ramettes A4', '3.000', '10.000');

        $this->assertNotNull($alert);
        $this->assertSame('low_stock', $alert->ruleCode);
        $this->assertSame('low_stock:prd-1', $alert->dedupKey());
        $this->assertSame('Stock bas : Ramettes A4 (3.000 restants, seuil 10.000)', $alert->message);
    }

    public function test_no_alert_when_stock_equals_threshold(): void
    {
        $this->assertNull((new LowStockRule())->evaluate('org-1', 'prd-1', 'Ramettes A4', '10.000', '10.000'));
    }

    public function test_alert_just_below_threshold(): void
    {
        $this->assertNotNull((new LowStockRule())->evaluate('org-1', 'prd-1', 'Ramettes A4', '9.999', '10.000'));
    }

    public function test_no_alert_when_stock_is_above_threshold(): void
    {
        $this->assertNull((new LowStockRule())->evaluate('org-1', 'prd-1', 'Ramettes A4', '25.000', '10.000'));
    }

    public function test_same_product_gives_same_dedup_key(): void
    {
        $rule = new LowStockRule();
        $a = $rule->evaluate('org-1', 'prd-1', 'Ramettes A4', '3.000', '10.000');
        $b = $rule->evaluate('org-1', 'prd-1', 'Ramettes A4', '2.000', '10.000');

        $this->assertSame($a->dedupKey(), $b->dedupKey());
    }

    public function test_non_numeric_values_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new LowStockRule())->evaluate('org-1', 'prd-1', 'Ramettes A4', 'abc', '10.000');
    }
}
