<?php

declare(strict_types=1);

namespace Afree\Billing\Tests\Feature;

use Afree\Billing\Contracts\Events\InvoiceGenerated;
use Afree\Billing\Tests\Support\BillingTestHelpers;
use Afree\Sales\Contracts\Dto\DeliveredLine;
use Afree\Sales\Contracts\Events\OrderDelivered;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\TestCase;

final class InvoiceFromDeliveryTest extends TestCase
{
    use BillingTestHelpers;
    use RefreshDatabase;

    public function test_each_delivery_creates_one_draft_only_for_the_delivered_quantities(): void
    {
        Event::fake([InvoiceGenerated::class]);
        $org = $this->organization();
        $customer = $this->createCustomer($org);
        $order = (string) Str::uuid();
        $first = (string) Str::uuid();
        $last = (string) Str::uuid();
        $line = (string) Str::uuid();
        $product = (string) Str::uuid();

        $emit = static function (string $id, string $quantity, bool $complete) use ($org, $customer, $order, $line, $product): void {
            event(new OrderDelivered(
                organizationId: $org,
                correlationId: (string) Str::uuid(),
                orderId: $order,
                customerId: $customer,
                deliveryNoteId: $id,
                complete: $complete,
                currency: 'XAF',
                lines: [new DeliveredLine($line, $product, 'CAH-01', 'Cahier', 'product', 'pièce', $quantity, '1000.0000', '10.0000', '19.2500')],
            ));
        };

        $emit($first, '20.0000', false);
        $emit($first, '20.0000', false); // Replayed under a different event ID.
        $this->assertDatabaseCount('billing_invoices', 1);
        $this->assertDatabaseCount('billing_invoice_lines', 1);
        $this->assertDatabaseHas('billing_invoices', [
            'organization_id' => $org, 'order_id' => $order, 'delivery_note_id' => $first,
            'source' => 'order', 'status' => 'draft', 'number' => null,
            'subtotal_amount' => 18000, 'tax_amount' => 3465, 'total_amount' => 21465,
        ]);
        $id = DB::table('billing_invoices')->where('delivery_note_id', $first)->value('id');
        $this->assertDatabaseHas('billing_invoice_lines', [
            'invoice_id' => $id, 'reference' => 'CAH-01', 'quantity' => 20,
            'unit_price' => 1000, 'discount_amount' => 2000, 'total_amount' => 21465,
        ]);

        $emit($last, '10', true);
        $this->assertDatabaseCount('billing_invoices', 2);
        $this->assertDatabaseHas('billing_invoices', [
            'order_id' => $order, 'delivery_note_id' => $last,
            'subtotal_amount' => 9000, 'tax_amount' => 1733, 'total_amount' => 10733,
        ]);
        Event::assertDispatchedTimes(InvoiceGenerated::class, 2);
    }

    public function test_notification_without_delivery_snapshot_does_not_create_a_draft(): void
    {
        $org = $this->organization();
        event(new OrderDelivered($org, (string) Str::uuid(), (string) Str::uuid(),
            $this->createCustomer($org), (string) Str::uuid(), true));
        $this->assertDatabaseCount('billing_invoices', 0);
    }
}
