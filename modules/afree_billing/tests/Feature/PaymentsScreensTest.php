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
            'invoice_number' => 'FAC-WEB-01',
            'total_amount' => 50000,
            'balance_amount' => 50000,
            'due_date' => now()->subDays(3)->toDateString(),
        ]);
        $inv2 = $this->createInvoice($org, $customerId, [
            'invoice_number' => 'FAC-WEB-02',
            'total_amount' => 15000,
            'balance_amount' => 15000,
            'due_date' => now()->addDays(10)->toDateString(),
        ]);

        $this->declarePermission('billing.payment.create');
        $reader = $this->memberWith($org, ['billing.payment.read']);
        $cashier = $this->memberWith($org, ['billing.payment.read', 'billing.payment.create']);

        // Lecture seule : voit la liste et les impayés, mais pas l'écran de création (403)
        $this->actAs($reader, $org)->get('/espace/afree_billing/paiements')->assertOk()->assertSee('Paiements clients');
        $this->actAs($reader, $org)->get('/espace/afree_billing/impayes')->assertOk()->assertSee('FAC-WEB-01')->assertSee('Retard');
        $this->actAs($reader, $org)->get('/espace/afree_billing/paiements/nouveau')->assertForbidden();

        // Écran de création
        $this->actAs($cashier, $org)
            ->get('/espace/afree_billing/paiements/nouveau')
            ->assertOk()
            ->assertSee('Collège Horizon')
            ->assertSee('FAC-WEB-01');

        // Soumission Web : paiement de 30 000 FCFA avec 20 000 FCFA sur FAC-WEB-01 (reste 10 000 à affecter)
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

        // Affecter les 10 000 FCFA restants sur FAC-WEB-02 via le formulaire de détail
        $paymentId = basename((string) parse_url($showUrl, PHP_URL_PATH));
        $this->actAs($cashier, $org)->post('/espace/afree_billing/paiements/'.$paymentId.'/imputer', [
            'allocations' => [
                ['invoice_id' => (string) $inv2->id, 'amount' => '10000'],
            ],
        ])->assertRedirect('/espace/afree_billing/paiements/'.$paymentId);

        self::assertSame(30000, $inv1->fresh()->balance_amount);
        self::assertSame(5000, $inv2->fresh()->balance_amount);
    }
}
