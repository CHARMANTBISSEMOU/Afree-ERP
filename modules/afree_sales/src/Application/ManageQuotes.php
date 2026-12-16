<?php

declare(strict_types=1);

namespace Afree\Sales\Application;

use Afree\Catalog\Contracts\Services\PriceResolver;
use Afree\Catalog\Contracts\Services\ProductQuery;
use Afree\Catalog\Contracts\Services\UnitQuery;
use Afree\Partners\Contracts\Exceptions\PartnerArchived;
use Afree\Partners\Contracts\Exceptions\PartnerNotFound;
use Afree\Sales\Contracts\Events\QuoteAccepted;
use Afree\Sales\Contracts\Exceptions\SalesException;
use Afree\Sales\Domain\Quote\Decimal;
use Afree\Sales\Domain\Quote\QuoteCalculator;
use Afree\Sales\Domain\Quote\QuoteLineInput;
use Afree\Sales\Domain\Quote\QuoteStatus;
use Afree\Sales\Domain\Quote\QuoteTransitionException;
use Afree\Sales\Domain\Quote\QuoteWorkflow;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

final readonly class ManageQuotes
{
    public function __construct(
        private CustomerSnapshotter $customers,
        private ProductQuery $products,
        private PriceResolver $prices,
        private UnitQuery $units,
        private QuoteCalculator $calculator,
        private QuoteWorkflow $workflow,
    ) {}

    public function find(string $org, string $id, bool $lock = false): object
    {
        $query = DB::table('sales_quotes')->where('organization_id', $org)->where('id', $id);
        return ($lock ? $query->lockForUpdate() : $query)->first() ?? throw SalesException::notFound();
    }

    public function save(string $org, array $data, ?string $id = null): string
    {
        return DB::transaction(function () use ($org, $data, $id): string {
            $editing = $id !== null;
            $old = $editing ? $this->find($org, $id, true) : null;
            if ($old !== null && $this->status($old) !== QuoteStatus::Draft) {
                throw SalesException::conflict('Seul un devis en brouillon et encore valable peut être modifié.');
            }

            $issued = $old?->issued_on ?? now()->toDateString();
            if ($data['valid_until'] < $issued || $data['valid_until'] < now()->toDateString()) {
                throw SalesException::conflict('La date de validité ne peut pas être dans le passé.');
            }

            try {
                $customer = $this->customers->snapshot($org, $data['customer_id']);
            } catch (PartnerArchived | PartnerNotFound) {
                throw SalesException::conflict('Choisissez un client actif de cette organisation.');
            }
            $id ??= (string) Str::uuid7();
            $currency = null;
            $rows = [];
            $inputs = [];
            $now = now();
            foreach (array_values($data['lines']) as $position => $line) {
                $product = $this->products->findActive($org, $line['product_id']);
                if ($product === null) {
                    throw SalesException::conflict('Une ligne ne correspond pas à un article actif de cette organisation.');
                }
                $quantity = str_replace(',', '.', (string) $line['quantity']);
                $discount = str_replace(',', '.', (string) ($line['discount_percent'] ?? '0'));
                try {
                    $qty = Decimal::parse($quantity, 3, 'Quantité');
                    if ($qty < 1 || $qty > 100_000_000) {
                        throw new InvalidArgumentException('Indiquez une quantité strictement positive, au plus égale à 100 000.');
                    }
                    $price = $this->prices->resolve($org, $product->id, $quantity, new DateTimeImmutable($issued), $customer->customerId);
                } catch (InvalidArgumentException $e) {
                    throw SalesException::conflict($e->getMessage());
                }
                if ($price === null) {
                    throw SalesException::conflict('Aucun prix de vente applicable pour '.$product->name.'.');
                }
                $currency ??= $price->currency;
                if ($currency !== $price->currency) {
                    throw SalesException::conflict('Toutes les lignes doivent utiliser la même devise.');
                }
                $scale = $this->currencyScale($currency);
                try {
                    $enteredPrice = $line['unit_price'] ?? null;
                    $unitPrice = $enteredPrice !== null && $enteredPrice !== ''
                        ? Decimal::parse(str_replace(',', '.', (string) $enteredPrice), $scale, 'Prix unitaire HT')
                        : Decimal::parse($price->unitPriceExclTax, $scale, 'Prix Catalogue');
                    $tax = Decimal::parse($price->taxRate, 2, 'Taxe');
                    $discountRate = Decimal::parse($discount, 2, 'Remise');

                    if ($unitPrice > 1_000_000_000 || $tax > 10_000 || $discountRate > 10_000) {
                        throw new InvalidArgumentException('Quantité, prix, taxe ou remise hors des limites du devis.');
                    }
                } catch (InvalidArgumentException $e) {
                    throw SalesException::conflict($e->getMessage());
                }
                $inputs[] = new QuoteLineInput($unitPrice, $quantity, $discount, $price->taxRate);
                $rows[] = [
                    'id' => (string) Str::uuid7(), 'organization_id' => $org, 'quote_id' => $id,
                    'position' => $position + 1, 'product_id' => $product->id, 'sku_snapshot' => $product->sku,
                    'label_snapshot' => $product->name, 'type_snapshot' => $product->type,
                    'unit_snapshot' => $this->units->findUnit($org, $product->unitId)?->code
                        ?? throw SalesException::conflict('L’unité de vente de '.$product->name.' est indisponible.'),
                    'unit_price_snapshot' => Decimal::format($unitPrice, $scale), 'tax_rate_snapshot' => $price->taxRate,
                    'quantity' => $quantity, 'discount_percent' => $discount, 'created_at' => $now, 'updated_at' => $now,
                ];
            }
            if ($currency === null) {
                throw SalesException::conflict('Ajoutez au moins une ligne au devis.');
            }
            $scale = $this->currencyScale($currency);
            $totals = $this->calculator->quote($inputs);
            if ($totals->totalMinor > 90_000_000_000_000) {
                throw SalesException::conflict('Le montant du devis est trop élevé.');
            }
            $values = [
                'customer_id' => $customer->customerId, 'customer_name' => $customer->name,
                'customer_reference' => $customer->reference, 'customer_tax_id' => $customer->taxId,
                'billing_address_snapshot' => $customer->billingAddress === null ? null : json_encode($customer->billingAddress, JSON_THROW_ON_ERROR),
                'payment_term_days' => $customer->paymentTermDays, 'valid_until' => $data['valid_until'],
                'currency' => $currency, 'subtotal' => Decimal::format($totals->subtotalMinor, $scale),
                'tax_total' => Decimal::format($totals->taxMinor, $scale), 'total' => Decimal::format($totals->totalMinor, $scale),
                'notes' => $data['notes'] ?? null, 'updated_at' => $now,
            ];
            if ($editing) {
                DB::table('sales_quotes')->where('organization_id', $org)->where('id', $id)->update($values);
                DB::table('sales_quote_lines')->where('organization_id', $org)->where('quote_id', $id)->delete();
            } else {
                $this->insertNumberedQuote($org, $issued, $values + [
                    'id' => $id, 'organization_id' => $org, 'status' => QuoteStatus::Draft->value,
                    'issued_on' => $issued, 'created_at' => $now,
                ]);
            }
            foreach ($rows as $i => &$row) {
                $row['line_subtotal'] = Decimal::format($totals->lines[$i]->netMinor, $scale);
                $row['line_tax'] = Decimal::format($totals->lines[$i]->taxMinor, $scale);
                $row['line_total'] = Decimal::format($totals->lines[$i]->totalMinor, $scale);
            }
            unset($row);
            DB::table('sales_quote_lines')->insert($rows);

            return $id;
        }, 3);
    }

    /** @param array<string, mixed> $values */
    private function insertNumberedQuote(string $org, string $issued, array $values): void
    {
        $prefix = 'DEV-'.(new DateTimeImmutable($issued))->format('ym').'-';
        // The existing unique constraint arbitrates two requests choosing the same
        // number. On PostgreSQL a concurrent insert waits, then we read it and retry.
        // SQLite serializes writes; save() also retries transactions on lock contention.
        for ($attempt = 0; $attempt < 8; $attempt++) {
            $last = DB::table('sales_quotes')->where('organization_id', $org)
                ->where('number', 'like', $prefix.'%')
                ->orderByRaw('length(number) desc')->orderByDesc('number')->value('number');
            $next = $last === null ? 1 : (int) substr((string) $last, strlen($prefix)) + 1;
            $number = $prefix.str_pad((string) $next, 3, '0', STR_PAD_LEFT);
            if (DB::table('sales_quotes')->insertOrIgnore($values + ['number' => $number]) === 1) {
                return;
            }
        }
        throw SalesException::conflict('Impossible de réserver un numéro de devis. Veuillez réessayer.');
    }

    public function shift(string $org, string $id, QuoteStatus $target): void
    {
        DB::transaction(function () use ($org, $id, $target): void {
            $quote = $this->find($org, $id, true);
            $current = $this->status($quote);
            if ($current === $target) {
                return;
            }
            if ($current === QuoteStatus::Expired) {
                throw SalesException::conflict('Ce devis a dépassé sa date de validité.');
            }
            $valid = new DateTimeImmutable($quote->valid_until);
            $now = now()->toDateTimeImmutable();
            try {
                $next = match ($target) {
                    QuoteStatus::Accepted => $this->workflow->accept($current, $valid, $now),
                    QuoteStatus::Rejected => $this->workflow->reject($current, $valid, $now),
                    QuoteStatus::Sent => $current->canTransitionTo($target) ? $target : throw QuoteTransitionException::notAllowed($current, $target),
                    default => throw QuoteTransitionException::notAllowed($current, $target),
                };
            } catch (QuoteTransitionException $e) {
                throw SalesException::conflict($e->getMessage());
            }
            DB::table('sales_quotes')->where('organization_id', $org)->where('id', $id)->update([
                'status' => $next->value, 'updated_at' => $now,
                'accepted_at' => $next === QuoteStatus::Accepted ? $now : $quote->accepted_at,
                'rejected_at' => $next === QuoteStatus::Rejected ? $now : $quote->rejected_at,
            ]);
            if ($next === QuoteStatus::Accepted) {
                event(new QuoteAccepted($org, 'quote-accept-'.$id, $id, $quote->customer_id));
            }
        }, 3);
    }

    public function status(object $quote): QuoteStatus
    {
        return $this->workflow->refresh(QuoteStatus::from($quote->status), new DateTimeImmutable($quote->valid_until), now()->toDateTimeImmutable());
    }

    private function currencyScale(string $currency): int
    {
        return match ($currency) {
            'XAF', 'XOF' => 0,
            'EUR', 'USD' => 2,
            default => throw SalesException::conflict('Devise non prise en charge pour les devis : '.$currency),
        };
    }
}
