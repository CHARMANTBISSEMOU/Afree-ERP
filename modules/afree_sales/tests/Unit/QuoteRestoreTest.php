<?php

declare(strict_types=1);

namespace Afree\Sales\Tests\Unit;

use Afree\Sales\Domain\Quote\CustomerSnapshot;
use Afree\Sales\Domain\Quote\PricedQuoteLine;
use Afree\Sales\Domain\Quote\Quote;
use Afree\Sales\Domain\Quote\QuoteCalculator;
use Afree\Sales\Domain\Quote\QuoteLineInput;
use Afree\Sales\Domain\Quote\QuoteStatus;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class QuoteRestoreTest extends TestCase
{
    public function test_restauration_conserve_statut_et_totaux_sans_rejouer_les_regles(): void
    {
        $calc = new QuoteCalculator();
        $line = new PricedQuoteLine('p1', 'CAH-100', 'Cahier', 'stockable', 'PCE', 'XAF', 1500, '19.2500', '5.000', '10.0000',
            $calc->line(new QuoteLineInput(1500, '5.000', '10.0000', '19.2500')), 'line-1');

        $q = Quote::restore('q1', 'org-A', 'DEV-2026-0001',
            new CustomerSnapshot('c1', 'CLI-1', 'Client', null, null, 30),
            new DateTimeImmutable('2026-12-14'), new DateTimeImmutable('2026-12-31'),
            QuoteStatus::Accepted, 'XAF', [$line], null, new DateTimeImmutable('2026-12-20 10:00:00'), null);

        $this->assertSame(QuoteStatus::Accepted, $q->status());
        $this->assertSame(6750, $q->totals()->subtotalMinor);
        $this->assertSame(1299, $q->totals()->taxMinor);
        $this->assertSame(8049, $q->totals()->totalMinor);
        $this->assertSame('line-1', $q->lines()[0]->lineId);
        $this->assertSame('2026-12-20', $q->acceptedAt()->format('Y-m-d'));
    }
}
