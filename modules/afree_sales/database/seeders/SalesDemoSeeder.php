<?php

declare(strict_types=1);

namespace Afree\Sales\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Devis et commandes FICTIFS (papeterie) pour essayer les écrans en local. */
final class SalesDemoSeeder extends Seeder
{
    private const TAX_RATE = 19.25;

    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            return;
        }

        foreach (DB::table('base_organizations')->pluck('id') as $org) {
            $this->seedOrganization((string) $org);
        }
    }

    private function seedOrganization(string $org): void
    {
        $customer = DB::table('partners_partners')
            ->where('organization_id', $org)
            ->where('is_customer', true)
            ->where('status', 'active')
            ->orderBy('created_at')
            ->first();

        $products = DB::table('catalog_products as p')
            ->join('catalog_units as u', function ($join): void {
                $join->on('u.organization_id', '=', 'p.organization_id')->on('u.id', '=', 'p.unit_id');
            })
            ->where('p.organization_id', $org)
            ->whereNull('p.archived_at')
            ->orderBy('p.sku')
            ->limit(3)
            ->get(['p.id', 'p.sku', 'p.name', 'p.type', 'p.standard_price', 'p.currency', 'u.code as unit_code'])
            ->values();

        if ($customer === null || $products->count() < 2) {
            $this->command?->warn('Ventes : il faut au moins un client et deux articles (données Partenaires et Catalogue).');

            return;
        }

        // [numéro, statut, lignes [index article, quantité, remise %]]
        $quotes = [
            ['DEV-DEMO-001', 'draft', [[0, 10, 0], [1, 2, 0]]],
            ['DEV-DEMO-002', 'sent', [[0, 25, 5], [1, 4, 0]]],
            ['DEV-DEMO-003', 'accepted', [[0, 50, 10], [1, 6, 0]]],
            ['DEV-DEMO-004', 'refused', [[1, 3, 0]]],
        ];

        foreach ($quotes as [$number, $status, $lines]) {
            if (DB::table('sales_quotes')->where('organization_id', $org)->where('number', $number)->exists()) {
                continue;
            }
            DB::transaction(function () use ($org, $customer, $products, $number, $status, $lines): void {
                $this->createQuote($org, $customer, $products, $number, $status, $lines);
            });
        }
    }

    private function createQuote(string $org, object $customer, $products, string $number, string $status, array $lines): void
    {
        $now = now();
        $quoteId = (string) Str::uuid();
        $rows = [];
        $subtotal = 0.0;
        $taxTotal = 0.0;

        foreach ($lines as $position => [$index, $quantity, $discount]) {
            $product = $products[$index];
            $price = (float) $product->standard_price;
            $net = round($quantity * $price * (1 - $discount / 100));
            $tax = round($net * self::TAX_RATE / 100);
            $subtotal += $net;
            $taxTotal += $tax;

            $rows[] = [
                'id' => (string) Str::uuid(), 'organization_id' => $org, 'quote_id' => $quoteId,
                'position' => $position + 1, 'product_id' => $product->id,
                'sku_snapshot' => $product->sku, 'label_snapshot' => $product->name,
                'type_snapshot' => $product->type, 'unit_snapshot' => $product->unit_code,
                'unit_price_snapshot' => $this->money($price), 'tax_rate_snapshot' => number_format(self::TAX_RATE, 4, '.', ''),
                'quantity' => number_format($quantity, 3, '.', ''), 'discount_percent' => number_format($discount, 4, '.', ''),
                'line_subtotal' => $this->money($net), 'line_tax' => $this->money($tax), 'line_total' => $this->money($net + $tax),
                'created_at' => $now, 'updated_at' => $now,
            ];
        }

        $currency = (string) $products[0]->currency;

        DB::table('sales_quotes')->insert([
            'id' => $quoteId, 'organization_id' => $org, 'number' => $number,
            'customer_id' => $customer->id, 'customer_name' => $customer->name,
            'customer_reference' => $customer->reference, 'customer_tax_id' => $customer->tax_id ?? null,
            'payment_term_days' => 30, 'issued_on' => $now->toDateString(),
            'valid_until' => $now->copy()->addDays(30)->toDateString(),
            'status' => $status, 'currency' => $currency,
            'subtotal' => $this->money($subtotal), 'tax_total' => $this->money($taxTotal),
            'total' => $this->money($subtotal + $taxTotal), 'notes' => 'Devis fictif (démonstration).',
            'accepted_at' => $status === 'accepted' ? $now : null,
            'rejected_at' => $status === 'refused' ? $now : null,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('sales_quote_lines')->insert($rows);

        if ($status === 'accepted') {
            $this->createOrder($org, $customer, $quoteId, $currency, $subtotal, $taxTotal, $rows);
        }
    }

    private function createOrder(string $org, object $customer, string $quoteId, string $currency, float $subtotal, float $taxTotal, array $quoteLines): void
    {
        $now = now();
        $orderId = (string) Str::uuid();

        DB::table('sales_orders')->insert([
            'id' => $orderId, 'organization_id' => $org, 'number' => 'CMD-DEMO-003', 'quote_id' => $quoteId,
            'customer_id' => $customer->id, 'customer_name' => $customer->name,
            'customer_reference' => $customer->reference, 'customer_tax_id' => $customer->tax_id ?? null,
            'payment_term_days' => 30, 'status' => 'draft', 'currency' => $currency,
            'subtotal' => $this->money($subtotal), 'tax_total' => $this->money($taxTotal),
            'total' => $this->money($subtotal + $taxTotal), 'created_at' => $now, 'updated_at' => $now,
        ]);

        $orderLines = [];
        foreach ($quoteLines as $line) {
            $orderLines[] = [
                'id' => (string) Str::uuid(), 'organization_id' => $org, 'order_id' => $orderId,
                'quote_line_id' => $line['id'], 'position' => $line['position'], 'product_id' => $line['product_id'],
                'sku_snapshot' => $line['sku_snapshot'], 'label_snapshot' => $line['label_snapshot'],
                'type_snapshot' => $line['type_snapshot'], 'unit_snapshot' => $line['unit_snapshot'],
                'unit_price_snapshot' => $line['unit_price_snapshot'], 'tax_rate_snapshot' => $line['tax_rate_snapshot'],
                'quantity' => $line['quantity'], 'delivered_quantity' => '0.000', 'discount_percent' => $line['discount_percent'],
                'line_subtotal' => $line['line_subtotal'], 'line_tax' => $line['line_tax'], 'line_total' => $line['line_total'],
                'created_at' => $now, 'updated_at' => $now,
            ];
        }
        DB::table('sales_order_lines')->insert($orderLines);
    }

    private function money(float $value): string
    {
        return number_format($value, 4, '.', '');
    }
}