<?php

declare(strict_types=1);

namespace Afree\Sales\Application;

use Afree\Sales\Application\Ports\QuoteEvents;
use Afree\Sales\Application\Ports\QuoteRepository;
use Afree\Sales\Contracts\Exceptions\SalesException;
use Afree\Sales\Domain\Quote\PricedQuoteLine;
use Afree\Sales\Domain\Quote\Quote;
use Afree\Sales\Domain\Quote\QuoteLineException;
use Afree\Sales\Domain\Quote\QuoteTransitionException;
use Afree\Sales\Domain\Quote\QuoteWorkflow;
use DateTimeImmutable;

/**
 * Cas d'usage des devis. Les droits sont vérifiés par les routes avant l'appel.
 * Erreurs : introuvable ou autre organisation = SalesException::notFound ;
 * action impossible dans l'état actuel = SalesException::conflict.
 */
final class QuoteService
{
    public function __construct(
        private readonly QuoteRepository $quotes,
        private readonly CustomerSnapshotter $customers,
        private readonly QuoteLinePricer $pricer,
        private readonly QuoteEvents $events,
        private readonly QuoteWorkflow $workflow = new QuoteWorkflow(),
    ) {}

    /**
     * @param list<array{product_id: string, quantity: string, discount_percent?: string}> $lines
     *
     * @throws \InvalidArgumentException données invalides (422)
     * @throws QuoteLineException        article ou prix indisponible (422)
     */
    public function create(
        string $organizationId,
        string $customerId,
        DateTimeImmutable $issuedOn,
        DateTimeImmutable $validUntil,
        array $lines,
        ?string $notes = null,
    ): Quote {
        $customer = $this->customers->snapshot($organizationId, $customerId);
        [$priced, $currency] = $this->priceLines($organizationId, $customerId, $issuedOn, $lines);

        $quote = Quote::draft(
            $this->quotes->newId(),
            $organizationId,
            $this->quotes->nextNumber($organizationId, (int) $issuedOn->format('Y')),
            $customer,
            $issuedOn,
            $validUntil,
            $currency,
            $priced,
            $notes,
        );
        $this->quotes->save($quote);

        return $quote;
    }

    /** @param list<array{product_id: string, quantity: string, discount_percent?: string}> $lines */
    public function updateDraft(
        string $organizationId,
        string $quoteId,
        DateTimeImmutable $issuedOn,
        DateTimeImmutable $validUntil,
        array $lines,
        ?string $notes = null,
    ): Quote {
        $quote = $this->load($organizationId, $quoteId);
        [$priced] = $this->priceLines($organizationId, $quote->customer->customerId, $issuedOn, $lines, $quote->currency);

        $this->guard(fn () => $quote->replaceContent($issuedOn, $validUntil, $priced, $notes));
        $this->quotes->save($quote);

        return $quote;
    }

    public function send(string $organizationId, string $quoteId, DateTimeImmutable $now): Quote
    {
        $quote = $this->load($organizationId, $quoteId);
        $this->guard(fn () => $quote->send($now));
        $this->quotes->save($quote);

        return $quote;
    }

    public function accept(string $organizationId, string $quoteId, string $correlationId, DateTimeImmutable $now): Quote
    {
        $quote = $this->load($organizationId, $quoteId);
        $this->guard(fn () => $quote->accept($this->workflow, $now));
        $this->quotes->save($quote);
        $this->events->accepted($organizationId, $correlationId, $quote->id, $quote->customer->customerId);

        return $quote;
    }

    public function refuse(string $organizationId, string $quoteId, DateTimeImmutable $now): Quote
    {
        $quote = $this->load($organizationId, $quoteId);
        $this->guard(fn () => $quote->refuse($this->workflow, $now));
        $this->quotes->save($quote);

        return $quote;
    }

    public function get(string $organizationId, string $quoteId): Quote
    {
        return $this->load($organizationId, $quoteId);
    }

    private function load(string $organizationId, string $quoteId): Quote
    {
        return $this->quotes->find($organizationId, $quoteId) ?? throw SalesException::notFound();
    }

    /** Transforme un refus de transition en conflit (409). */
    private function guard(callable $action): void
    {
        try {
            $action();
        } catch (QuoteTransitionException $e) {
            throw SalesException::conflict($e->getMessage());
        }
    }

    /**
     * @param list<array{product_id: string, quantity: string, discount_percent?: string}> $lines
     *
     * @return array{0: list<PricedQuoteLine>, 1: string} lignes et devise
     */
    private function priceLines(string $organizationId, string $customerId, DateTimeImmutable $date, array $lines, ?string $currency = null): array
    {
        if ($lines === []) {
            throw new \InvalidArgumentException('Un devis doit avoir au moins une ligne.');
        }
        $priced = [];
        foreach ($lines as $line) {
            $one = $this->pricer->price($organizationId, $line['product_id'], $line['quantity'], $line['discount_percent'] ?? '0', $date, $customerId, $currency);
            $currency ??= $one->currency;
            $priced[] = $one;
        }

        return [$priced, $currency];
    }
}
