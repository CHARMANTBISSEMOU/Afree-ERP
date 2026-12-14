<?php

declare(strict_types=1);

namespace Afree\Purchase\Application;

use Afree\Purchase\Contracts\Dto\PurchaseOrderSummary;
use Afree\Purchase\Contracts\Services\PurchaseOrderQuery;
use Afree\Purchase\Contracts\Services\PurchaseOrderStatusUpdater;
use Afree\Purchase\Domain\PurchaseDomainException;

/** Adaptateur public qui n'expose que les transitions contrôlées du workflow Achats. */
final readonly class EloquentPurchaseOrderStatusUpdater implements PurchaseOrderStatusUpdater
{
    public function __construct(private PurchaseOrderService $orders, private PurchaseOrderQuery $query) {}

    public function submit(string $organizationId, string $orderId, int $actorId, ?string $reason = null): PurchaseOrderSummary
    {
        $this->orders->submit($organizationId, $orderId, $actorId, $reason);
        return $this->summary($organizationId, $orderId);
    }

    public function approve(string $organizationId, string $orderId, int $actorId, ?string $reason = null): PurchaseOrderSummary
    {
        $this->orders->approve($organizationId, $orderId, $actorId, $reason);
        return $this->summary($organizationId, $orderId);
    }

    public function cancel(string $organizationId, string $orderId, int $actorId, ?string $reason = null): PurchaseOrderSummary
    {
        $this->orders->cancel($organizationId, $orderId, $actorId, $reason);
        return $this->summary($organizationId, $orderId);
    }

    private function summary(string $organizationId, string $orderId): PurchaseOrderSummary
    {
        return $this->query->findById($organizationId, $orderId)
            ?? throw new PurchaseDomainException('purchase.order_not_found', 'Commande fournisseur introuvable pour l’organisation active.', 404);
    }
}
