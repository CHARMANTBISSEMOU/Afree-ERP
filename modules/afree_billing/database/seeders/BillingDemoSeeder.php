<?php

declare(strict_types=1);

namespace Afree\Billing\Database\Seeders;

use Afree\Billing\Application\Payment\EnsureDefaultPaymentMethods;
use Afree\Billing\Application\Payment\RecordPayment;
use Afree\Billing\Application\Payment\RecordPaymentInput;
use Afree\Billing\Infrastructure\Models\BillingInvoice;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Jeu de données fictives de démonstration pour les paiements et impayés. */
final class BillingDemoSeeder extends Seeder
{
    public function run(): void
    {
        $organizationId = (string) (DB::table('base_organizations')->value('id') ?? '');
        if ($organizationId === '') {
            return;
        }

        app(EnsureDefaultPaymentMethods::class)->handle($organizationId);

        $customerId = (string) (DB::table('partners_partners')
            ->where('organization_id', $organizationId)
            ->where('is_customer', true)
            ->value('id') ?? '');

        if ($customerId === '') {
            $customerId = (string) Str::uuid();
            DB::table('partners_partners')->insert([
                'id' => $customerId,
                'organization_id' => $organizationId,
                'reference' => 'CLI-DEMO-01',
                'kind' => 'company',
                'name' => 'École Les Flamboyants (Démo)',
                'is_customer' => true,
                'is_supplier' => false,
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $invoice = BillingInvoice::query()->firstOrCreate(
            ['organization_id' => $organizationId, 'invoice_number' => 'FAC-DEMO-001'],
            [
                'id' => (string) Str::uuid7(),
                'customer_id' => $customerId,
                'customer_name' => 'École Les Flamboyants (Démo)',
                'customer_reference' => 'CLI-DEMO-01',
                'source' => 'manual',
                'currency' => 'XAF',
                'status' => 'issued',
                'subtotal_amount' => 50000,
                'tax_amount' => 0,
                'total_amount' => 50000,
                'paid_amount' => 0,
                'credit_note_amount' => 0,
                'balance_amount' => 50000,
                'issued_at' => now()->subDays(20),
                'due_date' => now()->subDays(5)->toDateString(),
            ],
        );

        app(RecordPayment::class)->handle(new RecordPaymentInput(
            organizationId: $organizationId,
            customerId: $customerId,
            paymentDate: now()->toDateString(),
            methodCode: 'cash',
            amount: 20000,
            currency: 'XAF',
            reference: null,
            idempotencyKey: 'demo:'.$organizationId.':payment-1',
            notes: 'Acompte de démonstration (20 000 FCFA sur 50 000 FCFA).',
            allocations: [
                ['invoice_id' => (string) $invoice->id, 'amount' => 20000],
            ],
        ));
    }
}
