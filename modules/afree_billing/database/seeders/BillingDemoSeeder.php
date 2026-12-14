<?php

declare(strict_types=1);

namespace Afree\Billing\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Factures FICTIVES pour essayer les écrans en local. */
final class BillingDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            return;
        }

        foreach (DB::table('base_organizations')->pluck('id') as $organization) {
            $this->invoice($organization, 'DEMO-001', 'École Les Acacias (fictif)', 'issued', 'Ramette de papier', 10, 5000);
            $this->invoice($organization, 'DEMO-002', 'Librairie du Centre (fictif)', 'draft', 'Cahier', 25, 500);
        }
    }

    private function invoice(string $organization, string $number, string $customer, string $status, string $label, int $quantity, int $price): void
    {
        // Relancer la commande ne crée pas de doublon.
        if (DB::table('billing_invoices')->where('organization_id', $organization)->where('number', $number)->exists()) {
            return;
        }

        $id = (string) Str::uuid();
        $total = $quantity * $price;

        DB::table('billing_invoices')->insert([
            'id' => $id, 'organization_id' => $organization, 'customer_id' => (string) Str::uuid(),
            'source' => 'manual', 'number' => $number, 'status' => $status, 'customer_name' => $customer,
            'currency' => 'XAF', 'subtotal_amount' => $total, 'total_amount' => $total,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('billing_invoice_lines')->insert([
            'id' => (string) Str::uuid(), 'organization_id' => $organization, 'invoice_id' => $id,
            'position' => 1, 'label' => $label, 'quantity' => $quantity, 'unit_price' => $price,
            'total_amount' => $total, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
