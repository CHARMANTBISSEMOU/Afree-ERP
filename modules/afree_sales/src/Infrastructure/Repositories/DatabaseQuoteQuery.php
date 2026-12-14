<?php

declare(strict_types=1);

namespace Afree\Sales\Infrastructure\Repositories;

use Afree\Sales\Application\Ports\QuoteRepository;
use Afree\Sales\Contracts\Dto\LineData;
use Afree\Sales\Contracts\Dto\QuoteData;
use Afree\Sales\Contracts\Dto\QuoteStatus as PublicQuoteStatus;
use Afree\Sales\Contracts\Exceptions\SalesException;
use Afree\Sales\Contracts\Services\QuoteQuery;
use Afree\Sales\Domain\Quote\Money;

/** Contrat public de lecture des devis (utilisé par la conversion en commande, Membre 2). */
final class DatabaseQuoteQuery implements QuoteQuery
{
    public function __construct(private readonly QuoteRepository $quotes) {}

    public function find(string $organizationId, string $id): QuoteData
    {
        $quote = $this->quotes->find($organizationId, $id) ?? throw SalesException::notFound();
        $c = $quote->currency;

        $lines = array_map(static fn ($l) => new LineData(
            (string) $l->lineId,
            $l->productId,
            $l->sku,
            $l->label,
            $l->type,
            $l->unit,
            $l->quantity,
            Money::toDecimal($l->unitPriceMinor, $c),
            $l->discountPercent,
            $l->taxPercent,
            Money::toDecimal($l->totals->netMinor, $c),
            Money::toDecimal($l->totals->taxMinor, $c),
            Money::toDecimal($l->totals->totalMinor, $c),
        ), $quote->lines());

        return new QuoteData(
            $quote->id,
            $quote->organizationId,
            $quote->number,
            $quote->customer->customerId,
            PublicQuoteStatus::from($quote->status()->value),
            $quote->validUntil()->format('Y-m-d'),
            $c,
            Money::toDecimal($quote->totals()->subtotalMinor, $c),
            Money::toDecimal($quote->totals()->taxMinor, $c),
            Money::toDecimal($quote->totals()->totalMinor, $c),
            $lines,
        );
    }
}
