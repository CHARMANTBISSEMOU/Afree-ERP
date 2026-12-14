<?php

declare(strict_types=1);

namespace Afree\Billing\Application\Invoice;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Billing\BillingServiceProvider;
use Afree\Billing\Contracts\Events\InvoiceGenerated;
use Afree\Billing\Contracts\Exceptions\BillingException;
use Afree\Billing\Domain\Money;
use Afree\Partners\Contracts\Services\CustomerQuery;
use Afree\Sales\Contracts\Dto\DeliveredLine;
use Afree\Sales\Contracts\Events\OrderDelivered;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** A delivery creates one draft on the existing Billing ledger, not an issued invoice. */
final class CreateInvoiceFromDelivery
{
    public function __construct(
        private readonly ModuleLifecycle $modules,
        private readonly CustomerQuery $customers,
    ) {}

    public function handle(OrderDelivered $delivery): void
    {
        // Historical Sales notifications did not contain a billable delivery snapshot.
        if (($delivery->currency ?? null) === null || ($delivery->lines ?? []) === []) {
            return;
        }

        $org = $delivery->organizationId;
        if (($this->modules->entries($org)[BillingServiceProvider::MODULE_ID]['state'] ?? null) !== 'active') {
            return;
        }

        DB::transaction(function () use ($delivery, $org): void {
            $existing = DB::table('billing_invoices')->where('organization_id', $org);
            if ((clone $existing)->where('delivery_note_id', $delivery->deliveryNoteId)->exists()) {
                return;
            }
            if ((clone $existing)->where('order_id', $delivery->orderId)->whereNull('delivery_note_id')->exists()) {
                throw BillingException::invalid('Une facture antérieure existe déjà pour cette commande sans détail de livraison.');
            }

            $customer = $this->customers->findById($org, $delivery->customerId);
            if ($customer === null) {
                throw BillingException::invalid('Client de la livraison introuvable dans cette organisation.');
            }
            $currency = Money::normalizeCurrency($delivery->currency);
            $subtotal = 0;
            $tax = 0;
            $id = (string) Str::uuid();
            $lines = [];
            foreach ($delivery->lines as $line) {
                $values = $this->snapshotLine($line, $currency);
                $subtotal = $this->add($subtotal, $values['total_amount'] - $values['tax_amount']);
                $tax = $this->add($tax, $values['tax_amount']);
                $lines[] = $values + [
                    'id' => (string) Str::uuid(),
                    'organization_id' => $org,
                    'invoice_id' => $id,
                    'position' => count($lines) + 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }

            $total = $this->add($subtotal, $tax);
            $address = $customer->billingAddress;
            $inserted = DB::table('billing_invoices')->insertOrIgnore([
                'id' => $id,
                'organization_id' => $org,
                'customer_id' => $customer->id,
                'order_id' => $delivery->orderId,
                'delivery_note_id' => $delivery->deliveryNoteId,
                'source' => 'order',
                'status' => 'draft',
                'customer_name' => $customer->name,
                'customer_tax_id' => $customer->taxId,
                'customer_address' => $address ? trim($address->line1.', '.$address->city) : null,
                'currency' => $currency,
                'subtotal_amount' => $subtotal,
                'tax_amount' => $tax,
                'total_amount' => $total,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            if ($inserted !== 1) {
                if ((clone $existing)->where('delivery_note_id', $delivery->deliveryNoteId)->exists()) {
                    return;
                }
                throw BillingException::invalid('Impossible d’enregistrer la facture de cette livraison.');
            }

            DB::table('billing_invoice_lines')->insert($lines);
            DB::afterCommit(fn () => event(new InvoiceGenerated(
                organizationId: $org,
                correlationId: $delivery->correlationId,
                invoiceId: $id,
                customerId: $delivery->customerId,
                orderId: $delivery->orderId,
                source: 'order',
                totalAmount: $total,
                currency: $currency,
            )));
        });
    }

    /** @return array{reference:string,label:string,quantity:string,unit_price:int,discount_amount:int,tax_rate:string,tax_amount:int,total_amount:int} */
    private function snapshotLine(DeliveredLine $line, string $currency): array
    {
        $quantity = $this->decimal($line->quantity);
        $taxRate = $this->decimal($line->taxRate);
        $discountRate = $this->decimal($line->discountPercent, 4);
        $price = $this->trimDecimal($line->unitPrice);
        if (! preg_match('/^\d{1,11}(?:\.\d{1,4})?$/D', $price)) {
            throw BillingException::invalid('Prix unitaire de livraison non pris en charge.');
        }
        $unit = Money::parseToMinorUnits($price, $currency);
        if ($quantity <= 0 || $unit < 0 || $taxRate > 100_000 || $discountRate > 1_000_000
            || Str::length($line->label) > 190 || Str::length($line->sku) > 60) {
            throw BillingException::invalid('Instantané de ligne de livraison invalide.');
        }
        $gross = $this->multiplyDivide($unit, $quantity, 1000);
        $discount = $this->multiplyDivide($gross, $discountRate, 1_000_000);
        $net = $gross - $discount;
        $tax = $this->multiplyDivide($net, $taxRate, 100_000);

        return [
            'reference' => $line->sku,
            'label' => $line->label,
            'quantity' => $line->quantity,
            'unit_price' => $unit,
            'discount_amount' => $discount,
            'tax_rate' => $line->taxRate,
            'tax_amount' => $tax,
            'total_amount' => $this->add($net, $tax),
        ];
    }

    private function trimDecimal(string $input): string
    {
        return str_contains($input, '.') ? rtrim(rtrim($input, '0'), '.') : $input;
    }

    private function decimal(string $input, int $scale = 3): int
    {
        $normalized = $this->trimDecimal($input);
        if (! preg_match('/^\d{1,11}(?:\.\d{1,'.$scale.'})?$/D', $normalized)) {
            throw BillingException::invalid('Précision de quantité, remise ou taxe non prise en charge.');
        }
        [$whole, $fraction] = array_pad(explode('.', $normalized, 2), 2, '');

        return (int) ($whole.str_pad($fraction, $scale, '0'));
    }

    /** Half-up exact arithmetic on nonnegative integer values without transient overflow. */
    private function multiplyDivide(int $x, int $y, int $divisor): int
    {
        $whole = intdiv($x, $divisor);
        if ($whole > 0 && $y > intdiv(PHP_INT_MAX, $whole)) {
            throw BillingException::invalid('Montant de livraison trop élevé.');
        }
        $tail = ($x % $divisor) * $y;

        return $this->add($whole * $y, intdiv($tail + intdiv($divisor, 2), $divisor));
    }

    private function add(int $x, int $y): int
    {
        if ($x > PHP_INT_MAX - $y) {
            throw BillingException::invalid('Montant total de livraison trop élevé.');
        }

        return $x + $y;
    }
}
