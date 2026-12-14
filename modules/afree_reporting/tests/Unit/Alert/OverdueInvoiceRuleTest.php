<?php

declare(strict_types=1);

namespace Afree\Reporting\Tests\Unit\Alert;

use Afree\Reporting\Domain\Alert\OverdueInvoiceRule;
use DateTimeImmutable;
use InvalidArgumentException;
use Tests\TestCase;

final class OverdueInvoiceRuleTest extends TestCase
{
    private function evaluate(string $due, string $balance, string $today, int $grace = 0)
    {
        return (new OverdueInvoiceRule())->evaluate(
            'org-1',
            'inv-1',
            'FAC-2026-0001',
            new DateTimeImmutable($due),
            $balance,
            new DateTimeImmutable($today),
            $grace,
        );
    }

    public function test_alert_when_due_date_passed_and_balance_positive(): void
    {
        $alert = $this->evaluate('2026-12-01', '178.88', '2026-12-13');

        $this->assertNotNull($alert);
        $this->assertSame('overdue_invoice:inv-1', $alert->dedupKey());
        $this->assertSame('Facture en retard : FAC-2026-0001 (échéance 2026-12-01, solde 178.88)', $alert->message);
    }

    public function test_no_alert_on_due_date(): void
    {
        $this->assertNull($this->evaluate('2026-12-13', '178.88', '2026-12-13'));
    }

    public function test_alert_the_day_after_due_date(): void
    {
        $this->assertNotNull($this->evaluate('2026-12-12', '178.88', '2026-12-13'));
    }

    public function test_no_alert_when_invoice_is_paid(): void
    {
        $this->assertNull($this->evaluate('2026-12-01', '0.00', '2026-12-13'));
    }

    public function test_no_alert_during_grace_period(): void
    {
        $this->assertNull($this->evaluate('2026-12-10', '50.00', '2026-12-13', 3));
        $this->assertNotNull($this->evaluate('2026-12-10', '50.00', '2026-12-14', 3));
    }

    public function test_negative_grace_days_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->evaluate('2026-12-01', '50.00', '2026-12-13', -1);
    }
}
