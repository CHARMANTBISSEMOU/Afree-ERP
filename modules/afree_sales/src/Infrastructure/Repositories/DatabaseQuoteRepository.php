<?php

declare(strict_types=1);

namespace Afree\Sales\Infrastructure\Repositories;

use Afree\Sales\Application\Ports\QuoteRepository;
use Afree\Sales\Domain\Quote\CustomerSnapshot;
use Afree\Sales\Domain\Quote\Money;
use Afree\Sales\Domain\Quote\PricedQuoteLine;
use Afree\Sales\Domain\Quote\Quote;
use Afree\Sales\Domain\Quote\QuoteCalculator;
use Afree\Sales\Domain\Quote\QuoteLineInput;
use Afree\Sales\Domain\Quote\QuoteStatus;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Enregistre les devis dans sales_quotes et sales_quote_lines (tables du module uniquement).
 * Toute lecture est filtrée par organization_id : un devis d'une autre entreprise reste introuvable.
 */
final class DatabaseQuoteRepository implements QuoteRepository
{
    public function __construct(private readonly QuoteCalculator $calculator = new QuoteCalculator()) {}

    public function find(string $organizationId, string $id): ?Quote
    {
        $row = DB::table('sales_quotes')->where('organization_id', $organizationId)->where('id', $id)->first();
        if ($row === null) {
            return null;
        }
        $lines = DB::table('sales_quote_lines')
            ->where('organization_id', $organizationId)->where('quote_id', $id)
            ->orderBy('position')->get();

        return $this->hydrate($row, $lines->all());
    }

    public function save(Quote $quote): void
    {
        DB::transaction(function () use ($quote): void {
            $now = now();
            $header = [
                'organization_id' => $quote->organizationId,
                'number' => $quote->number,
                'customer_id' => $quote->customer->customerId,
                'customer_name' => $quote->customer->name,
                'customer_reference' => $quote->customer->reference,
                'customer_tax_id' => $quote->customer->taxId,
                'billing_address_snapshot' => $quote->customer->billingAddress === null ? null : json_encode($quote->customer->billingAddress, JSON_THROW_ON_ERROR),
                'payment_term_days' => $quote->customer->paymentTermDays,
                'issued_on' => $quote->issuedOn()->format('Y-m-d'),
                'valid_until' => $quote->validUntil()->format('Y-m-d'),
                'status' => $quote->status()->value,
                'currency' => $quote->currency,
                'subtotal' => Money::toDecimal($quote->totals()->subtotalMinor, $quote->currency),
                'tax_total' => Money::toDecimal($quote->totals()->taxMinor, $quote->currency),
                'total' => Money::toDecimal($quote->totals()->totalMinor, $quote->currency),
                'notes' => $quote->notes(),
                'accepted_at' => $quote->acceptedAt()?->format('Y-m-d H:i:s'),
                'rejected_at' => $quote->refusedAt()?->format('Y-m-d H:i:s'), // colonne historique : refus
                'updated_at' => $now,
            ];

            $exists = DB::table('sales_quotes')->where('organization_id', $quote->organizationId)->where('id', $quote->id)->exists();
            if ($exists) {
                DB::table('sales_quotes')->where('organization_id', $quote->organizationId)->where('id', $quote->id)->update($header);
            } else {
                DB::table('sales_quotes')->insert(['id' => $quote->id, 'created_at' => $now] + $header);
            }

            DB::table('sales_quote_lines')->where('organization_id', $quote->organizationId)->where('quote_id', $quote->id)->delete();
            $position = 0;
            foreach ($quote->lines() as $line) {
                DB::table('sales_quote_lines')->insert([
                    'id' => (string) Str::uuid7(),
                    'organization_id' => $quote->organizationId,
                    'quote_id' => $quote->id,
                    'position' => ++$position,
                    'product_id' => $line->productId,
                    'sku_snapshot' => $line->sku,
                    'label_snapshot' => $line->label,
                    'type_snapshot' => $line->type,
                    'unit_snapshot' => $line->unit,
                    'unit_price_snapshot' => Money::toDecimal($line->unitPriceMinor, $quote->currency),
                    'tax_rate_snapshot' => $line->taxPercent,
                    'quantity' => $line->quantity,
                    'discount_percent' => $line->discountPercent,
                    'line_subtotal' => Money::toDecimal($line->totals->netMinor, $quote->currency),
                    'line_tax' => Money::toDecimal($line->totals->taxMinor, $quote->currency),
                    'line_total' => Money::toDecimal($line->totals->totalMinor, $quote->currency),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        });
    }

    public function nextNumber(string $organizationId, int $year): string
    {
        $prefix = sprintf('DEV-%d-', $year);
        $last = DB::table('sales_quotes')->where('organization_id', $organizationId)->where('number', 'like', $prefix.'%')->max('number');
        $next = $last === null ? 1 : ((int) substr((string) $last, strlen($prefix))) + 1;

        return sprintf('%s%04d', $prefix, $next);
    }

    public function newId(): string
    {
        return (string) Str::uuid7();
    }

    /** @param list<object> $lineRows */
    private function hydrate(object $row, array $lineRows): Quote
    {
        $currency = (string) $row->currency;
        $address = $row->billing_address_snapshot === null ? null : json_decode((string) $row->billing_address_snapshot, true, 512, JSON_THROW_ON_ERROR);

        $lines = array_map(function (object $l) use ($currency): PricedQuoteLine {
            $unitPriceMinor = Money::toMinor((string) $l->unit_price_snapshot, $currency);
            $quantity = (string) $l->quantity;
            $discount = (string) $l->discount_percent;
            $tax = (string) $l->tax_rate_snapshot;

            return new PricedQuoteLine(
                (string) $l->product_id, (string) $l->sku_snapshot, (string) $l->label_snapshot,
                (string) $l->type_snapshot, (string) $l->unit_snapshot, $currency,
                $unitPriceMinor, $tax, $quantity, $discount,
                $this->calculator->line(new QuoteLineInput($unitPriceMinor, $quantity, $discount, $tax)),
                (string) $l->id,
            );
        }, $lineRows);

        return Quote::restore(
            (string) $row->id,
            (string) $row->organization_id,
            (string) $row->number,
            new CustomerSnapshot(
                (string) $row->customer_id,
                (string) ($row->customer_reference ?? ''),
                (string) $row->customer_name,
                $row->customer_tax_id === null ? null : (string) $row->customer_tax_id,
                $address,
                $row->payment_term_days === null ? null : (int) $row->payment_term_days,
            ),
            new DateTimeImmutable((string) $row->issued_on),
            new DateTimeImmutable((string) $row->valid_until),
            QuoteStatus::from((string) $row->status),
            $currency,
            $lines,
            $row->notes === null ? null : (string) $row->notes,
            $row->accepted_at === null ? null : new DateTimeImmutable((string) $row->accepted_at),
            $row->rejected_at === null ? null : new DateTimeImmutable((string) $row->rejected_at),
        );
    }
}
