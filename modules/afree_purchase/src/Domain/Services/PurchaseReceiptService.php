<?php

declare(strict_types=1);

namespace Afree\Purchase\Domain\Services;

use Afree\Purchase\Contracts\Dto\StockReceiptItemInput;
use Afree\Purchase\Contracts\Dto\StockReceiptResult;
use Afree\Purchase\Contracts\Services\StockReceiver;
use Afree\Purchase\Domain\Enums\PurchaseOrderStatus;
use Afree\Purchase\Domain\Exceptions\PurchaseDomainException;
use Afree\Purchase\Domain\Money\DecimalMath;

final class PurchaseReceiptService
{
    public function __construct(
        private readonly StockReceiver ,
        private readonly PurchaseOrderTotalsCalculator ,
    ) {}

    /**
     * @param list<string> 
     * @param list<array{
     *   line_id: string,
     *   product_id: string,
     *   unit: string,
     *   ordered_quantity: string,
     *   received_quantity: string,
     *   negotiated_unit_price: string,
     *   discount_amount?: string,
     *   tax_amount?: string
     * }> 
     * @param list<array{
     *   line_id: string,
     *   warehouse_id: string,
     *   quantity: string,
     *   receipt_reference: string,
     *   idempotency_key: string
     * }> 
     * @param array<string, array{
     *   status: string,
     *   updated_lines: list<array<string, mixed>>,
     *   movement_references: list<string>
     * }> 
     * @return array{
     *   idempotent_replay: bool,
     *   order_status: PurchaseOrderStatus,
     *   updated_lines: list<array<string, mixed>>,
     *   totals: array<string, mixed>,
     *   movement_references: list<string>
     * }
     */
    public function processReceipt(
        string ,
        PurchaseOrderStatus ,
        array ,
        array ,
        array ,
        string ,
        array  = [],
        ?callable  = null,
        int  = 2,
    ): array {
        if (!in_array('purchase.receipt.create', , true)) {
            throw PurchaseDomainException::unauthorized('purchase.receipt.create');
        }

        if (isset([])) {
             = [];

            return [
                'idempotent_replay' => true,
                'order_status' => PurchaseOrderStatus::from(['status']),
                'updated_lines' => ['updated_lines'],
                'totals' => ->totalsCalculator->calculate(['updated_lines'], ),
                'movement_references' => ['movement_references'],
            ];
        }

        if (!in_array(, [
            PurchaseOrderStatus::Approved,
            PurchaseOrderStatus::Open,
            PurchaseOrderStatus::PartiallyReceived,
        ], true)) {
            throw PurchaseDomainException::orderNotReceivable(->value);
        }

         = [];
        foreach ( as ) {
            [['line_id']] = ;
        }

         = [];
         = [];

        try {
            foreach ( as ) {
                 = ['line_id'];
                if (!isset([])) {
                    throw PurchaseDomainException::invalidReceiptQuantity(, ['quantity'], '0.000000');
                }

                 = [];
                 = DecimalMath::subtractQuantity(['ordered_quantity'], ['received_quantity'], 6);

                if (
                    DecimalMath::compareDecimal(['quantity'], '0', 6) <= 0
                    || DecimalMath::compareDecimal(['quantity'], , 6) > 0
                ) {
                    throw PurchaseDomainException::invalidReceiptQuantity(, ['quantity'], );
                }

                 = new StockReceiptItemInput(
                    productId: ['product_id'],
                    quantity: DecimalMath::formatScaledInt(DecimalMath::parseScaledInt(['quantity'], 6), 6),
                    unit: ['unit'],
                    warehouseId: ['warehouse_id'],
                    receiptLineReference: ['receipt_reference'],
                    idempotencyKey: ['idempotency_key'],
                );

                /** @var StockReceiptResult  */
                 = ->stockReceiver->receive(, );
                if (!->accepted) {
                    throw PurchaseDomainException::stockReceiptRejected(, ->message);
                }

                 = DecimalMath::formatScaledInt(
                    DecimalMath::parseScaledInt(['received_quantity'], 6) + DecimalMath::parseScaledInt(['quantity'], 6),
                    6
                );
                []['received_quantity'] = ;
                [] = ;
                if (->movementReference !== '') {
                    [] = ->movementReference;
                }
            }
        } catch (PurchaseDomainException ) {
            if ( !== null) {
                (, );
            }

            throw ;
        }

         = array_values();
         = ->totalsCalculator->calculate(, );

         = true;
         = false;
        foreach (['lines'] as ) {
             = DecimalMath::parseScaledInt(['received_quantity'], 6);
             = DecimalMath::parseScaledInt(['remaining_quantity'], 6);

            if ( > 0) {
                 = true;
            }
            if ( > 0) {
                 = false;
            }
        }

         = match (true) {
             &&  => PurchaseOrderStatus::Closed,
             => PurchaseOrderStatus::PartiallyReceived,
            default => ,
        };

        return [
            'idempotent_replay' => false,
            'order_status' => ,
            'updated_lines' => ,
            'totals' => ,
            'movement_references' => ,
        ];
    }
}