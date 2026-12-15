<?php

declare(strict_types=1);

namespace Afree\Billing\Application\Payment;

use Afree\Billing\Infrastructure\Models\BillingInvoice;
use Afree\Sales\Contracts\Dto\BillingStatus;
use Afree\Sales\Contracts\Exceptions\SalesException;
use Afree\Sales\Contracts\Services\OrderStatusUpdater;

/** Notifie le module Ventes lorsqu'une commande est intégralement soldée par paiement ou avoir. */
final class OrderSettlementNotifier
{
    public static function notifyIfSettled(string $organizationId, string $orderId): void
    {
        if (! interface_exists(OrderStatusUpdater::class) || ! app()->bound(OrderStatusUpdater::class)) {
            return;
        }

        $hasOpenInvoices = BillingInvoice::query()
            ->where('organization_id', $organizationId)
            ->where('order_id', $orderId)
            ->whereIn('status', ['draft', 'issued', 'partially_paid', 'partially_credited'])
            ->exists();

        if ($hasOpenInvoices) {
            return;
        }

        try {
            app(OrderStatusUpdater::class)->updateBillingStatus(
                $organizationId,
                $orderId,
                BillingStatus::Paid,
            );
        } catch (SalesException) {
            // La commande peut déjà être marquée payée ou dans un état terminal.
        }
    }
}
