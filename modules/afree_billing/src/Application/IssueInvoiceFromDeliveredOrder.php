<?php

declare(strict_types=1);

namespace Afree\Billing\Application;

use Afree\Billing\Application\Ports\InvoiceWriter;
use Afree\Billing\Contracts\Dto\InvoiceData;
use Afree\Billing\Contracts\Events\InvoiceIssued;
use Afree\Billing\Contracts\Services\InvoiceIssuer;
use Afree\Billing\Contracts\Services\InvoiceQuery;
use Afree\Partners\Contracts\Services\CustomerQuery;
use Afree\Partners\Contracts\Exceptions\PartnerNotFound;
use Afree\Sales\Contracts\Dto\BillingStatus;
use Afree\Sales\Contracts\Dto\OrderStatus;
use Afree\Sales\Contracts\Exceptions\SalesException;
use Afree\Sales\Contracts\Services\OrderQuery;
use Afree\Sales\Contracts\Services\OrderStatusUpdater;
use Illuminate\Support\Facades\DB;

final class IssueInvoiceFromDeliveredOrder implements InvoiceIssuer
{
    public function __construct(
        private readonly OrderQuery $orders,
        private readonly OrderStatusUpdater $orderStatus,
        private readonly CustomerQuery $customers,
        private readonly InvoiceQuery $invoices,
        private readonly InvoiceWriter $writer,
    ) {}

    public function issueFromDeliveredOrder(string $organizationId, string $orderId, string $correlationId): InvoiceData
    {
        return DB::transaction(function () use ($organizationId, $orderId, $correlationId): InvoiceData {
            $order = $this->orders->find($organizationId, $orderId);
            if ($order->status !== OrderStatus::Delivered) {
                throw SalesException::conflict('Seule une commande entièrement livrée peut être facturée.');
            }

            $existing = $this->invoices->findForOrder($organizationId, $orderId);
            if ($existing !== null) {
                if ($order->billingStatus === BillingStatus::NotInvoiced) {
                    $this->orderStatus->updateBillingStatus($organizationId, $orderId, BillingStatus::Invoiced);
                }

                return $existing;
            }

            if ($order->billingStatus !== BillingStatus::NotInvoiced) {
                throw SalesException::conflict('La commande est déjà facturée.');
            }

            $customer = $this->customers->findById($organizationId, $order->customerId);
            if ($customer === null) {
                throw new PartnerNotFound($order->customerId);
            }

            $result = $this->writer->createFromOrder($order, $customer);
            $invoice = $result['invoice'];
            $this->orderStatus->updateBillingStatus($organizationId, $orderId, BillingStatus::Invoiced);

            if ($result['created']) {
                event(new InvoiceIssued(
                    organizationId: $invoice->organizationId,
                    correlationId: $correlationId,
                    invoiceId: $invoice->id,
                    invoiceNumber: $invoice->number,
                    orderId: $invoice->orderId,
                    customerId: $invoice->customerId,
                    currency: $invoice->currency,
                    totalAmount: $invoice->totalAmount,
                ));
            }

            return $invoice;
        });
    }
}
