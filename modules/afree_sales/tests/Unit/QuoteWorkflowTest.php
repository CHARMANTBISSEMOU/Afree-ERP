<?php

declare(strict_types=1);

namespace Afree\Sales\Tests\Unit;

use Afree\Sales\Domain\Quote\QuoteStatus;
use Afree\Sales\Domain\Quote\QuoteTransitionException;
use Afree\Sales\Domain\Quote\QuoteWorkflow;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class QuoteWorkflowTest extends TestCase
{
    private function day(string $d): DateTimeImmutable
    {
        return new DateTimeImmutable($d);
    }

    public function test_accepter_un_devis_envoye_valide(): void
    {
        $w = new QuoteWorkflow();
        $this->assertSame(QuoteStatus::Accepted, $w->accept(QuoteStatus::Sent, $this->day('2026-12-31'), $this->day('2026-12-31 18:00')));
    }

    public function test_refuser_un_devis_envoye(): void
    {
        $w = new QuoteWorkflow();
        $this->assertSame(QuoteStatus::Rejected, $w->reject(QuoteStatus::Sent, $this->day('2026-12-31'), $this->day('2026-12-20')));
    }

    public function test_devis_perime_non_acceptable(): void
    {
        $this->expectException(QuoteTransitionException::class);
        (new QuoteWorkflow())->accept(QuoteStatus::Sent, $this->day('2026-12-31'), $this->day('2027-01-01'));
    }

    public function test_devis_brouillon_non_acceptable_ni_refusable(): void
    {
        $w = new QuoteWorkflow();
        foreach (['accept', 'reject'] as $action) {
            try {
                $w->$action(QuoteStatus::Draft, $this->day('2026-12-31'), $this->day('2026-12-20'));
                $this->fail('Un brouillon ne doit pas être '.$action);
            } catch (QuoteTransitionException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_devis_deja_refuse_non_acceptable(): void
    {
        $this->expectException(QuoteTransitionException::class);
        (new QuoteWorkflow())->accept(QuoteStatus::Rejected, $this->day('2026-12-31'), $this->day('2026-12-20'));
    }

    public function test_devis_accepte_non_refusable(): void
    {
        $this->expectException(QuoteTransitionException::class);
        (new QuoteWorkflow())->reject(QuoteStatus::Accepted, $this->day('2026-12-31'), $this->day('2026-12-20'));
    }

    public function test_refresh_bascule_en_expire(): void
    {
        $w = new QuoteWorkflow();
        $this->assertSame(QuoteStatus::Expired, $w->refresh(QuoteStatus::Sent, $this->day('2026-12-31'), $this->day('2027-01-01')));
        $this->assertSame(QuoteStatus::Sent, $w->refresh(QuoteStatus::Sent, $this->day('2026-12-31'), $this->day('2026-12-31')));
        $this->assertSame(QuoteStatus::Accepted, $w->refresh(QuoteStatus::Accepted, $this->day('2026-12-31'), $this->day('2027-06-01')));
    }
}
