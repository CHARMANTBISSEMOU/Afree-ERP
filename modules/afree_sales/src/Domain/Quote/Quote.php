<?php

declare(strict_types=1);

namespace Afree\Sales\Domain\Quote;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Devis : données copiées, lignes, totaux exacts (unités mineures) et statut.
 * Toute modification de contenu exige le statut « brouillon ».
 */
final class Quote
{
    /** @param list<PricedQuoteLine> $lines */
    private function __construct(
        public readonly string $id,
        public readonly string $organizationId,
        public readonly string $number,
        public readonly CustomerSnapshot $customer,
        private DateTimeImmutable $issuedOn,
        private DateTimeImmutable $validUntil,
        private QuoteStatus $status,
        public readonly string $currency,
        private array $lines,
        private QuoteTotals $totals,
        private ?string $notes,
        private ?DateTimeImmutable $acceptedAt = null,
        private ?DateTimeImmutable $refusedAt = null,
    ) {}

    /** @param list<PricedQuoteLine> $lines */
    public static function draft(
        string $id,
        string $organizationId,
        string $number,
        CustomerSnapshot $customer,
        DateTimeImmutable $issuedOn,
        DateTimeImmutable $validUntil,
        string $currency,
        array $lines,
        ?string $notes = null,
    ): self {
        self::assertContent($issuedOn, $validUntil, $lines);

        return new self($id, $organizationId, $number, $customer, $issuedOn, $validUntil, QuoteStatus::Draft, $currency, $lines, self::totalsOf($lines), $notes);
    }

    /**
     * Reconstitue un devis lu en base. Aucune règle de transition n'est rejouée.
     *
     * @param list<PricedQuoteLine> $lines
     */
    public static function restore(
        string $id,
        string $organizationId,
        string $number,
        CustomerSnapshot $customer,
        DateTimeImmutable $issuedOn,
        DateTimeImmutable $validUntil,
        QuoteStatus $status,
        string $currency,
        array $lines,
        ?string $notes,
        ?DateTimeImmutable $acceptedAt,
        ?DateTimeImmutable $refusedAt,
    ): self {
        return new self($id, $organizationId, $number, $customer, $issuedOn, $validUntil, $status, $currency, $lines, self::totalsOf($lines), $notes, $acceptedAt, $refusedAt);
    }

    /** @param list<PricedQuoteLine> $lines */
    public function replaceContent(DateTimeImmutable $issuedOn, DateTimeImmutable $validUntil, array $lines, ?string $notes): void
    {
        if (! $this->status->isEditable()) {
            throw QuoteTransitionException::notEditable($this->status);
        }
        self::assertContent($issuedOn, $validUntil, $lines);
        $this->issuedOn = $issuedOn;
        $this->validUntil = $validUntil;
        $this->lines = $lines;
        $this->totals = self::totalsOf($lines);
        $this->notes = $notes;
    }

    public function send(DateTimeImmutable $now): void
    {
        if (QuoteStatus::isExpired($this->validUntil, $now)) {
            throw QuoteTransitionException::expired();
        }
        $this->move(QuoteStatus::Sent);
    }

    public function accept(QuoteWorkflow $workflow, DateTimeImmutable $now): void
    {
        $this->status = $workflow->accept($this->status, $this->validUntil, $now);
        $this->acceptedAt = $now;
    }

    public function refuse(QuoteWorkflow $workflow, DateTimeImmutable $now): void
    {
        $this->status = $workflow->refuse($this->status, $this->validUntil, $now);
        $this->refusedAt = $now;
    }

    public function status(): QuoteStatus
    {
        return $this->status;
    }

    public function issuedOn(): DateTimeImmutable
    {
        return $this->issuedOn;
    }

    public function validUntil(): DateTimeImmutable
    {
        return $this->validUntil;
    }

    /** @return list<PricedQuoteLine> */
    public function lines(): array
    {
        return $this->lines;
    }

    public function totals(): QuoteTotals
    {
        return $this->totals;
    }

    public function notes(): ?string
    {
        return $this->notes;
    }

    public function acceptedAt(): ?DateTimeImmutable
    {
        return $this->acceptedAt;
    }

    public function refusedAt(): ?DateTimeImmutable
    {
        return $this->refusedAt;
    }

    private function move(QuoteStatus $to): void
    {
        if (! $this->status->canTransitionTo($to)) {
            throw QuoteTransitionException::notAllowed($this->status, $to);
        }
        $this->status = $to;
    }

    /** @param list<PricedQuoteLine> $lines */
    private static function assertContent(DateTimeImmutable $issuedOn, DateTimeImmutable $validUntil, array $lines): void
    {
        if ($lines === []) {
            throw new InvalidArgumentException('Un devis doit avoir au moins une ligne.');
        }
        if ($validUntil->format('Y-m-d') < $issuedOn->format('Y-m-d')) {
            throw new InvalidArgumentException('La date de validité précède la date du devis.');
        }
    }

    /** @param list<PricedQuoteLine> $lines */
    private static function totalsOf(array $lines): QuoteTotals
    {
        $net = array_sum(array_map(static fn (PricedQuoteLine $l) => $l->totals->netMinor, $lines));
        $tax = array_sum(array_map(static fn (PricedQuoteLine $l) => $l->totals->taxMinor, $lines));

        return new QuoteTotals(array_map(static fn (PricedQuoteLine $l) => $l->totals, $lines), $net, $tax, $net + $tax);
    }
}
