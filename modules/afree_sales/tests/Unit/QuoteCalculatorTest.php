<?php

declare(strict_types=1);

namespace Afree\Sales\Tests\Unit;

use Afree\Sales\Domain\Quote\QuoteCalculator;
use Afree\Sales\Domain\Quote\QuoteLineInput;
use Afree\Sales\Domain\Quote\QuoteStatus;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class QuoteCalculatorTest extends TestCase
{
    public function test_ligne_papeterie_avec_remise_et_taxe(): void
    {
        // 5 cahiers à 1 500 XAF, remise 10 %, TVA 19,25 %
        $l = (new QuoteCalculator())->line(new QuoteLineInput(1500, '5', '10', '19.25'));
        $this->assertSame(7500, $l->grossMinor);
        $this->assertSame(750, $l->discountMinor);
        $this->assertSame(6750, $l->netMinor);
        $this->assertSame(1299, $l->taxMinor);   // 6750 x 19,25 % = 1299,375 -> 1299
        $this->assertSame(8049, $l->totalMinor);
    }

    public function test_totaux_devis_sont_la_somme_des_lignes(): void
    {
        $t = (new QuoteCalculator())->quote([
            new QuoteLineInput(1500, '5', '10', '19.25'),
            new QuoteLineInput(250, '12', '0', '19.25'),
        ]);
        $this->assertSame(6750 + 3000, $t->subtotalMinor);
        $this->assertSame(1299 + 578, $t->taxMinor);
        $this->assertSame($t->subtotalMinor + $t->taxMinor, $t->totalMinor);
    }

    public function test_quantite_decimale_et_arrondi_half_up(): void
    {
        $l = (new QuoteCalculator())->line(new QuoteLineInput(333, '1.5'));
        $this->assertSame(500, $l->grossMinor); // 499,5 -> 500
    }

    public function test_pas_de_float_derive(): void
    {
        $l = (new QuoteCalculator())->line(new QuoteLineInput(10, '0.1'));
        $this->assertSame(1, $l->grossMinor);
    }

    public function test_remise_100_pour_cent(): void
    {
        $l = (new QuoteCalculator())->line(new QuoteLineInput(1000, '2', '100', '19.25'));
        $this->assertSame(0, $l->totalMinor);
    }

    public function test_entrees_invalides(): void
    {
        $c = new QuoteCalculator();
        foreach ([
            new QuoteLineInput(100, '0'),
            new QuoteLineInput(100, '-1'),
            new QuoteLineInput(100, '1.0001'),
            new QuoteLineInput(100, '1', '100.01'),
            new QuoteLineInput(-5, '1'),
        ] as $bad) {
            try {
                $c->line($bad);
                $this->fail('exception attendue');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_statuts_et_transitions(): void
    {
        $this->assertTrue(QuoteStatus::Draft->isEditable());
        $this->assertFalse(QuoteStatus::Sent->isEditable());
        $this->assertTrue(QuoteStatus::Sent->canTransitionTo(QuoteStatus::Accepted));
        $this->assertFalse(QuoteStatus::Rejected->canTransitionTo(QuoteStatus::Accepted));
        $this->assertTrue(QuoteStatus::Accepted->isConvertible());
        $this->assertFalse(QuoteStatus::Rejected->isConvertible());
        $this->assertFalse(QuoteStatus::Expired->isConvertible());
    }

    public function test_expiration_jour_de_validite_inclus(): void
    {
        $v = new DateTimeImmutable('2026-12-31');
        $this->assertFalse(QuoteStatus::isExpired($v, new DateTimeImmutable('2026-12-31 18:00')));
        $this->assertTrue(QuoteStatus::isExpired($v, new DateTimeImmutable('2027-01-01')));
    }
}
