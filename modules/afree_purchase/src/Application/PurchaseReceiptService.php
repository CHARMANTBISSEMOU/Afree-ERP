<?php

declare(strict_types=1);

namespace Afree\Purchase\Application;

use Afree\Purchase\Application\Ports\StockReceiptLineRequest;
use Afree\Purchase\Application\Ports\StockReceiptRequest;
use Afree\Purchase\Application\Ports\StockReceiver;
use Afree\Purchase\Application\Ports\StockReceptionRejectedException;
use Afree\Purchase\Domain\MoneyCalculator;
use Afree\Purchase\Domain\PurchaseDomainException;
use Afree\Purchase\Domain\PurchaseOrderStateMachine;
use Afree\Purchase\Domain\PurchaseOrderStatus;
use Afree\Purchase\Contracts\Events\GoodsReceived;
use Afree\Purchase\Infrastructure\Models\PurchaseOrder;
use Afree\Purchase\Infrastructure\Models\PurchaseOrderLine;
use Afree\Purchase\Infrastructure\Models\PurchaseOrderStatusHistory;
use Afree\Purchase\Infrastructure\Models\PurchaseReceipt;
use Afree\Purchase\Infrastructure\Models\PurchaseReceiptLine;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Traitement des réceptions fournisseurs (partielles/complètes, idempotence, appel StockReceiver).
 */
final class PurchaseReceiptService
{
    public function __construct(
        private readonly StockReceiver $stockReceiver,
    ) {}

    /**
     * @param  list<array{purchase_order_line_id: string, quantity: string}>  $lines
     * @return array{receipt: PurchaseReceipt, replayed: bool}
     */
    public function receive(
        string $organizationId,
        string $orderId,
        string $warehouseId,
        string $idempotencyKey,
        array $lines,
        int $actorId,
    ): array {
        $normalizedKey = trim($idempotencyKey);
        if ($normalizedKey === '') {
            throw new PurchaseDomainException(
                'purchase.idempotency_key_required',
                'La clé d’idempotence est obligatoire pour enregistrer une réception.',
                422
            );
        }

        if ($lines === []) {
            throw new PurchaseDomainException(
                'purchase.empty_receipt_lines',
                'Une réception doit contenir au moins une ligne.',
                422
            );
        }

        $requestedMap = $this->normalizeRequestedLines($lines);

        return DB::transaction(function () use (
            $organizationId,
            $orderId,
            $warehouseId,
            $normalizedKey,
            $requestedMap,
            $actorId
        ): array {
            $order = PurchaseOrder::query()
                ->where('organization_id', $organizationId)
                ->where('id', $orderId)
                ->lockForUpdate()
                ->first();

            if ($order === null) {
                throw new PurchaseDomainException(
                    'purchase.order_not_found',
                    'Commande fournisseur introuvable pour l’organisation active.',
                    404
                );
            }

            // Relire la réception après le verrou de commande pour détecter un rejeu concurrent.
            $existing = PurchaseReceipt::query()
                ->where('organization_id', $organizationId)
                ->where('idempotency_key', $normalizedKey)
                ->lockForUpdate()
                ->with('lines')
                ->first();

            if ($existing !== null) {
                $this->assertReplayMatches($existing, $orderId, $warehouseId, $requestedMap);

                return ['receipt' => $existing, 'replayed' => true];
            }

            if (! PurchaseOrderStateMachine::canReceive($order->status)) {
                throw new PurchaseDomainException(
                    'purchase.order_not_receivable',
                    'Cette commande n’est pas ouverte à la réception.',
                    422
                );
            }

            $orderLines = PurchaseOrderLine::query()
                ->where('organization_id', $organizationId)
                ->where('purchase_order_id', $order->id)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $receiptRef = $this->nextReference($organizationId);
            $now = now();

            $receipt = PurchaseReceipt::create([
                'organization_id' => $organizationId,
                'purchase_order_id' => $order->id,
                'reference' => $receiptRef,
                'warehouse_id' => $warehouseId,
                'idempotency_key' => $normalizedKey,
                'status' => 'validated',
                'received_at' => $now,
                'created_by' => $actorId,
            ]);

            $portLines = [];
            $createdLines = [];
            $lineIndex = 1;

            foreach ($requestedMap as $orderLineId => $qty) {
                /** @var PurchaseOrderLine|null $orderLine */
                $orderLine = $orderLines->get($orderLineId);
                if ($orderLine === null) {
                    throw new PurchaseDomainException(
                        'purchase.order_line_not_found',
                        'Ligne de commande introuvable dans cette commande ou cette organisation.',
                        422
                    );
                }

                if (bccomp($qty, (string) $orderLine->remaining_qty, 3) > 0) {
                    throw new PurchaseDomainException(
                        'purchase.quantity_exceeds_remaining',
                        sprintf(
                            'La quantité reçue (%s) dépasse le reste à recevoir (%s) pour l’article %s.',
                            $qty,
                            (string) $orderLine->remaining_qty,
                            $orderLine->product_sku_snapshot
                        ),
                        422
                    );
                }

                $newReceived = bcadd((string) $orderLine->received_qty, $qty, 3);
                $newRemaining = bcsub((string) $orderLine->remaining_qty, $qty, 3);

                $orderLine->update([
                    'received_qty' => $newReceived,
                    'remaining_qty' => $newRemaining,
                ]);

                $lineRef = sprintf('%s-L%d', $receiptRef, $lineIndex++);

                $receiptLine = PurchaseReceiptLine::create([
                    'organization_id' => $organizationId,
                    'purchase_receipt_id' => $receipt->id,
                    'purchase_order_line_id' => $orderLine->id,
                    'product_id' => $orderLine->product_id,
                    'warehouse_id' => $warehouseId,
                    'unit_code' => $orderLine->unit_code,
                    'quantity' => $qty,
                    'receipt_line_reference' => $lineRef,
                    'created_at' => $now,
                ]);

                $createdLines[] = $receiptLine;
                $portLines[] = new StockReceiptLineRequest(
                    purchaseOrderLineId: $orderLine->id,
                    productId: $orderLine->product_id,
                    unitCode: $orderLine->unit_code,
                    quantity: $qty,
                    receiptLineReference: $lineRef,
                );
            }

            $allReceived = $orderLines->every(
                static fn (PurchaseOrderLine $l): bool => bccomp((string) $l->remaining_qty, '0.000', 3) === 0
            );

            $fromStatus = $order->status;
            $targetStatus = $allReceived ? PurchaseOrderStatus::Received : PurchaseOrderStatus::PartiallyReceived;
            PurchaseOrderStateMachine::transition($fromStatus, $targetStatus);

            $order->update([
                'status' => $targetStatus,
                'updated_by' => $actorId,
            ]);

            PurchaseOrderStatusHistory::create([
                'organization_id' => $organizationId,
                'purchase_order_id' => $order->id,
                'from_status' => $fromStatus->value,
                'to_status' => $targetStatus->value,
                'actor_id' => $actorId,
                'reason' => 'Réception '.$receiptRef,
                'created_at' => $now,
            ]);

            try {
                $result = $this->stockReceiver->receive(
                    $organizationId,
                    new StockReceiptRequest(
                        purchaseOrderId: $order->id,
                        purchaseOrderReference: $order->reference,
                        receiptReference: $receiptRef,
                        warehouseId: $warehouseId,
                        idempotencyKey: $normalizedKey,
                        lines: $portLines,
                        actorId: $actorId,
                    )
                );
            } catch (StockReceptionRejectedException $e) {
                throw new PurchaseDomainException(
                    'purchase.stock_reception_rejected',
                    $e->getMessage(),
                    422
                );
            }

            foreach ($createdLines as $receiptLine) {
                $movementRef = $result->movementReferences[$receiptLine->receipt_line_reference] ?? null;
                if ($movementRef !== null) {
                    $receiptLine->update(['stock_movement_reference' => $movementRef]);
                }
            }

            event(new GoodsReceived($organizationId, $order->id, $receipt->id, $receipt->reference, $actorId));

            return ['receipt' => $receipt->load('lines'), 'replayed' => false];
        });
    }

    /**
     * @param  list<array{purchase_order_line_id: string, quantity: string}>  $lines
     * @return array<string, string>
     */
    private function normalizeRequestedLines(array $lines): array
    {
        $map = [];
        foreach ($lines as $line) {
            $lineId = $line['purchase_order_line_id'];
            if (isset($map[$lineId])) {
                throw new PurchaseDomainException(
                    'purchase.duplicate_receipt_line',
                    'Une ligne de commande ne peut apparaître qu’une fois par réception.',
                    422
                );
            }

            try {
                $qty = MoneyCalculator::format((string) $line['quantity'], 3);
            } catch (InvalidArgumentException $e) {
                throw new PurchaseDomainException('purchase.invalid_quantity', $e->getMessage(), 422);
            }

            if (bccomp($qty, '0.000', 3) <= 0) {
                throw new PurchaseDomainException(
                    'purchase.invalid_quantity',
                    'La quantité reçue doit être strictement positive.',
                    422
                );
            }

            $map[$lineId] = $qty;
        }

        return $map;
    }

    /** @param array<string, string> $requestedMap */
    private function assertReplayMatches(
        PurchaseReceipt $existing,
        string $orderId,
        string $warehouseId,
        array $requestedMap,
    ): void {
        if ($existing->purchase_order_id !== $orderId || $existing->warehouse_id !== $warehouseId) {
            throw new PurchaseDomainException(
                'purchase.idempotency_conflict',
                'Cette clé d’idempotence correspond à une autre commande ou un autre entrepôt.',
                409
            );
        }

        $existingMap = [];
        foreach ($existing->lines as $line) {
            $existingMap[$line->purchase_order_line_id] = MoneyCalculator::format((string) $line->quantity, 3);
        }

        ksort($existingMap);
        $sortedRequested = $requestedMap;
        ksort($sortedRequested);

        if ($existingMap !== $sortedRequested) {
            throw new PurchaseDomainException(
                'purchase.idempotency_conflict',
                'Cette clé d’idempotence a déjà été utilisée avec des lignes ou quantités différentes.',
                409
            );
        }
    }

    private function nextReference(string $organizationId): string
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['purchase_receipts:'.$organizationId]);
        }

        $prefix = 'REC-'.now()->format('Y').'-';
        $last = PurchaseReceipt::query()
            ->where('organization_id', $organizationId)
            ->where('reference', 'like', $prefix.'%')
            ->max('reference');

        $next = $last === null ? 1 : ((int) substr((string) $last, strlen($prefix))) + 1;

        return $prefix.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }
}
