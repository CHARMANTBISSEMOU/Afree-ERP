<?php

declare(strict_types=1);

namespace Afree\Billing\Tests\Feature;

use Afree\Billing\Tests\Support\BillingTestHelpers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class PaymentsScreensTest extends TestCase
{
    use BillingTestHelpers;
    use RefreshDatabase;

    public function test_screens_render_record_partial_payment_and_allocate_remainder(): void
    {
        $org = $this->organization();
        $customerId = $this->createCustomer($org, 'Collège Horizon');
        $inv1 = $this->createInvoice($org, $customerId, [
            'number' => 'FAC-WEB-01',
            'total_amount' => 50000,
            'due_date' => now()->subDays(3)->toDateString(),
        ]);
        $inv2 = $this->createInvoice($org, $customerId, [
            'number' => 'FAC-WEB-02',
            'total_amount' => 15000,
            'due_date' => now()->addDays(10)->toDateString(),
        ]);

        $this->declarePermission('billing.payment.create');
        $reader = $this->memberWith($org, ['billing.payment.read']);
        $cashier = $this->memberWith($org, ['billing.payment.read', 'billing.payment.create']);

        $this->actAs($reader, $org)->get('/espace/afree_billing/paiements')->assertOk()->assertSee('Paiements clients');
        $this->actAs($reader, $org)->get('/espace/afree_billing/impayes')->assertOk()->assertSee('FAC-WEB-01')->assertSee('Retard');
        $this->actAs($reader, $org)->get('/espace/afree_billing/paiements/nouveau')->assertForbidden();

        $this->actAs($cashier, $org)
            ->get('/espace/afree_billing/paiements/nouveau')
            ->assertOk()
            ->assertSee('Collège Horizon')
            ->assertSee('FAC-WEB-01');

        $post = $this->actAs($cashier, $org)->post('/espace/afree_billing/paiements', [
            'customer_id' => $customerId,
            'payment_date' => '2026-12-13',
            'method_code' => 'cash',
            'amount' => '30 000',
            'currency' => 'XAF',
            'idempotency_key' => 'web-pay-1',
            'allocations' => [
                ['invoice_id' => (string) $inv1->id, 'amount' => '20 000'],
                ['invoice_id' => (string) $inv2->id, 'amount' => ''],
            ],
        ]);
        $post->assertRedirect();
        $showUrl = $post->headers->get('Location');
        self::assertIsString($showUrl);

        $this->actAs($cashier, $org)->get($showUrl)
            ->assertOk()
            ->assertSee('30 000 FCFA')
            ->assertSee('10 000 FCFA')
            ->assertSee('FAC-WEB-01')
            ->assertSee('Affecter le reste disponible');

        $paymentId = basename((string) parse_url($showUrl, PHP_URL_PATH));
        $this->actAs($cashier, $org)->post('/espace/afree_billing/paiements/'.$paymentId.'/imputer', [
            'allocations' => [
                ['invoice_id' => (string) $inv2->id, 'amount' => '10000'],
            ],
        ])->assertRedirect('/espace/afree_billing/paiements/'.$paymentId);

        self::assertSame(30000, $inv1->fresh()->computedBalanceAmount());
        self::assertSame(5000, $inv2->fresh()->computedBalanceAmount());
    }

    public function test_lookup_invoice_by_number_returns_payload_and_enforces_rules_and_isolation(): void
    {
        $org = $this->organization();
        $otherOrg = $this->organization();
        $customerId = $this->createCustomer($org, 'Librairie Centrale');
        $otherCustomerId = $this->createCustomer($otherOrg, 'Autre Client');

        $issued = $this->createInvoice($org, $customerId, [
            'number' => 'FAC-WEB-01',
            'total_amount' => 45000,
            'status' => 'issued',
        ]);
        $this->createInvoice($org, $customerId, [
            'number' => 'FAC-DRAFT-01',
            'total_amount' => 10000,
            'status' => 'draft',
        ]);
        $this->createInvoice($org, $customerId, [
            'number' => 'FAC-CANC-01',
            'total_amount' => 10000,
            'status' => 'cancelled',
        ]);
        $this->createInvoice($org, $customerId, [
            'number' => 'FAC-PAID-01',
            'total_amount' => 12000,
            'status' => 'paid',
        ]);
        $this->createInvoice($otherOrg, $otherCustomerId, [
            'number' => 'FAC-OTHER-01',
            'total_amount' => 25000,
            'status' => 'issued',
        ]);

        $this->declarePermission('billing.payment.create');
        $reader = $this->memberWith($org, ['billing.payment.read']);
        $cashier = $this->memberWith($org, ['billing.payment.read', 'billing.payment.create']);

        $this->actAs($reader, $org)
            ->getJson('/espace/afree_billing/paiements/facture-par-numero?number=FAC-WEB-01')
            ->assertForbidden();

        $this->actAs($cashier, $org)
            ->getJson('/espace/afree_billing/paiements/facture-par-numero?number=%20fac-web-01%20')
            ->assertOk()
            ->assertJson([
                'ok' => true,
                'invoice' => [
                    'id' => (string) $issued->id,
                    'invoice_number' => 'FAC-WEB-01',
                    'customer_id' => $customerId,
                    'currency' => 'XAF',
                    'balance_amount' => 45000,
                    'balance_input' => '45000',
                ],
            ]);

        $this->actAs($cashier, $org)
            ->getJson('/espace/afree_billing/paiements/facture-par-numero?number=FAC-OTHER-01')
            ->assertNotFound()
            ->assertJson(['ok' => false, 'code' => 'INVOICE_NOT_FOUND']);

        $this->actAs($cashier, $org)
            ->getJson('/espace/afree_billing/paiements/facture-par-numero?number=FAC-INEXISTANTE')
            ->assertNotFound()
            ->assertJson(['ok' => false, 'code' => 'INVOICE_NOT_FOUND']);

        $this->actAs($cashier, $org)
            ->getJson('/espace/afree_billing/paiements/facture-par-numero?number=FAC-DRAFT-01')
            ->assertUnprocessable()
            ->assertJson(['ok' => false, 'code' => 'INVOICE_DRAFT']);

        $this->actAs($cashier, $org)
            ->getJson('/espace/afree_billing/paiements/facture-par-numero?number=FAC-CANC-01')
            ->assertUnprocessable()
            ->assertJson(['ok' => false, 'code' => 'INVOICE_CANCELLED']);

        $this->actAs($cashier, $org)
            ->getJson('/espace/afree_billing/paiements/facture-par-numero?number=FAC-PAID-01')
            ->assertUnprocessable()
            ->assertJson(['ok' => false, 'code' => 'INVOICE_ALREADY_SETTLED']);
    }

    public function test_create_screen_loads_invoice_by_number_and_completes_payment(): void
    {
        $org = $this->organization();
        $customerId = $this->createCustomer($org, 'Entreprise Horizon');
        $invoice = $this->createInvoice($org, $customerId, [
            'number' => 'FAC-LOAD-01',
            'total_amount' => 35000,
            'status' => 'issued',
        ]);

        $this->declarePermission('billing.invoice.read');
        $this->declarePermission('billing.payment.create');
        $cashier = $this->memberWith($org, ['billing.invoice.read', 'billing.payment.read', 'billing.payment.create']);

        $this->actAs($cashier, $org)
            ->get('/espace/afree_billing/factures/'.$invoice->id)
            ->assertOk()
            ->assertSee('Enregistrer un paiement');

        $this->actAs($cashier, $org)
            ->get('/espace/afree_billing/paiements/nouveau?invoice_number=FAC-LOAD-01')
            ->assertOk()
            ->assertSee('FAC-LOAD-01')
            ->assertSee('Entreprise Horizon')
            ->assertSee('35 000 FCFA')
            ->assertSee('Facture FAC-LOAD-01 chargée');

        $this->actAs($cashier, $org)
            ->get('/espace/afree_billing/paiements/nouveau?invoice_number=FAC-INCONNUE')
            ->assertOk()
            ->assertSee('Aucune facture trouvée avec le numéro');

        $post = $this->actAs($cashier, $org)->post('/espace/afree_billing/paiements', [
            'customer_id' => $customerId,
            'payment_date' => '2026-12-15',
            'method_code' => 'cash',
            'amount' => '35000',
            'currency' => 'XAF',
            'idempotency_key' => 'web-load-pay-1',
            'allocations' => [
                ['invoice_id' => (string) $invoice->id, 'amount' => '35000'],
            ],
        ]);
        $post->assertRedirect();

        $fresh = $invoice->fresh();
        self::assertSame('paid', $fresh->status);
        self::assertSame(0, $fresh->computedBalanceAmount());
    }

    public function test_web_exports_csv_and_shows_invoices_tab_only_with_permission(): void
    {
        $org = $this->organization();
        $customerId = $this->createCustomer($org, 'Client Export Web');
        $inv = $this->createInvoice($org, $customerId, [
            'number' => 'FAC-EXP-01',
            'total_amount' => 40000,
            'due_date' => now()->subDays(2)->toDateString(),
        ]);

        $this->declarePermission('billing.invoice.read');
        $this->declarePermission('billing.payment.create');
        $paymentReaderOnly = $this->memberWith($org, ['billing.payment.read']);
        $fullReader = $this->memberWith($org, ['billing.payment.read', 'billing.invoice.read', 'billing.payment.create']);

        $this->actAs($paymentReaderOnly, $org)
            ->get('/espace/afree_billing/paiements')
            ->assertOk()
            ->assertSee('Exporter CSV')
            ->assertDontSee('href="'.route('billing.invoices.index').'"', false);

        $this->actAs($fullReader, $org)
            ->get('/espace/afree_billing/paiements')
            ->assertOk()
            ->assertSee('href="'.route('billing.invoices.index').'"', false);

        $this->actAs($fullReader, $org)->post('/espace/afree_billing/paiements', [
            'customer_id' => $customerId,
            'payment_date' => '2026-12-15',
            'method_code' => 'cash',
            'amount' => '15000',
            'currency' => 'XAF',
            'idempotency_key' => 'web-export-1',
            'allocations' => [['invoice_id' => (string) $inv->id, 'amount' => '15000']],
        ])->assertRedirect();

        $payCsv = (string) $this->actAs($paymentReaderOnly, $org)
            ->get('/espace/afree_billing/paiements/export.csv')
            ->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->getContent();
        self::assertStringContainsString('Date,Client,', $payCsv);
        self::assertStringContainsString('Client Export Web', $payCsv);
        self::assertStringContainsString('FAC-EXP-01', $payCsv);

        $recCsv = (string) $this->actAs($paymentReaderOnly, $org)
            ->get('/espace/afree_billing/impayes/export.csv')
            ->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->getContent();
        self::assertStringContainsString('Facture,Client,', $recCsv);
        self::assertStringContainsString('FAC-EXP-01', $recCsv);
        self::assertStringContainsString('25000', $recCsv);
    }
}
