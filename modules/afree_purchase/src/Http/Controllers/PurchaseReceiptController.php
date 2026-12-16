<?php

declare(strict_types=1);

namespace Afree\Purchase\Http\Controllers;

use Afree\Purchase\Application\PurchaseReceiptService;
use Afree\Purchase\Domain\MoneyCalculator;
use Afree\Purchase\Domain\PurchaseDomainException;
use Afree\Purchase\Http\Requests\StorePurchaseReceiptRequest;
use Afree\Purchase\Infrastructure\Models\PurchaseReceipt;
use Afree\Purchase\Infrastructure\Models\PurchaseReceiptLine;
use Afree\Purchase\Security\PurchaseGate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

/**
 * Contrôleur mince pour les réceptions fournisseurs : autorisation, validation et délégation uniquement.
 */
final class PurchaseReceiptController
{
    use InteractsWithPurchaseRequests;

    public function __construct(
        private readonly PurchaseReceiptService $receipts,
        private readonly PurchaseGate $gate,
    ) {}

    protected function gate(): PurchaseGate
    {
        return $this->gate;
    }

    public function store(StorePurchaseReceiptRequest $request, string $order): JsonResponse|RedirectResponse
    {
        $this->requirePermission($request, 'purchase.receipt.create');
        $data = $request->validated();

        try {
            $result = $this->receipts->receive(
                $this->org($request),
                $order,
                (string) $data['warehouse_id'],
                (string) $data['idempotency_key'],
                $data['lines'],
                (int) $request->user()->id,
            );
        } catch (PurchaseDomainException $e) {
            return $this->domainError($request, $e);
        }

        if ($this->isApi($request)) {
            $status = $result['replayed'] ? 200 : 201;

            return response()->json([
                'replayed' => $result['replayed'],
                'data' => $this->serializeReceipt($result['receipt']),
            ], $status);
        }

        $notice = $result['replayed']
            ? 'Cette réception était déjà enregistrée. Aucun mouvement de stock supplémentaire n’a été créé.'
            : 'Réception enregistrée et stock mis à jour.';

        if ($this->gate->allows((int) $request->user()->id, $this->org($request), 'purchase.order.read')) {
            return redirect()->route('purchase.orders.show', $order)->with('purchase_receipt_notice', $notice);
        }

        return redirect()->route('purchase.receipts.index')->with('purchase_receipt_notice', $notice);
    }

    /** @return array<string, mixed> */
    private function serializeReceipt(PurchaseReceipt $receipt): array
    {
        return [
            'id' => $receipt->id,
            'purchase_order_id' => $receipt->purchase_order_id,
            'reference' => $receipt->reference,
            'warehouse_id' => $receipt->warehouse_id,
            'idempotency_key' => $receipt->idempotency_key,
            'status' => $receipt->status,
            'received_at' => $receipt->received_at?->toIso8601String(),
            'lines' => $receipt->lines->map(static fn (PurchaseReceiptLine $l): array => [
                'id' => $l->id,
                'purchase_order_line_id' => $l->purchase_order_line_id,
                'product_id' => $l->product_id,
                'quantity' => MoneyCalculator::format((string) $l->quantity, 3),
                'receipt_line_reference' => $l->receipt_line_reference,
                'stock_movement_reference' => $l->stock_movement_reference,
            ])->all(),
        ];
    }
}
