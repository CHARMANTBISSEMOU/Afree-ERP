<?php

declare(strict_types=1);

namespace Afree\Purchase\Application;

use Afree\Purchase\Domain\Money\DecimalMath;
use InvalidArgumentException;

final class PurchaseInputValidator
{
    /**
     * @param array<string, mixed> 
     * @return array{
     *   supplier_id: string,
     *   currency: string,
     *   lines: list<array{
     *     line_id: string,
     *     product_id: string,
     *     unit: ?string,
     *     ordered_quantity: string,
     *     received_quantity: string,
     *     negotiated_unit_price: string,
     *     discount_amount: string,
     *     tax_amount: string
     *   }>
     * }
     */
    public function validateDraftOrderPayload(array , int  = 2): array
    {
         = trim((string) (['supplier_id'] ?? ''));
        if ( === '') {
            throw new InvalidArgumentException('supplier_id is required.');
        }

         = strtoupper(trim((string) (['currency'] ?? 'XAF')));
        if ( === '' || !preg_match('/^[A-Z]{3}$/', )) {
            throw new InvalidArgumentException('currency must be a 3-letter ISO code.');
        }

         = ['lines'] ?? null;
        if (!is_array() ||  === []) {
            throw new InvalidArgumentException('At least one order line is required.');
        }

         = [];
        foreach ( as  => ) {
            if (!is_array()) {
                throw new InvalidArgumentException("Line at index {} must be an array.");
            }

             = trim((string) (['line_id'] ?? ''));
             = trim((string) (['product_id'] ?? ''));
            if ( === '' ||  === '') {
                throw new InvalidArgumentException("Line at index {} requires line_id and product_id.");
            }

             = (string) (['ordered_quantity'] ?? '');
             = DecimalMath::parseScaledInt(, 6);
            if ( <= 0) {
                throw new InvalidArgumentException("ordered_quantity on line {} must be greater than zero.");
            }

             = (string) (['received_quantity'] ?? '0');
             = DecimalMath::parseScaledInt(, 6);
            if ( < 0 ||  > ) {
                throw new InvalidArgumentException("received_quantity on line {} is out of bounds.");
            }

             = (string) (['negotiated_unit_price'] ?? '');
             = DecimalMath::parseScaledInt(, );
            if ( < 0) {
                throw new InvalidArgumentException("negotiated_unit_price on line {} cannot be negative.");
            }

             = (string) (['discount_amount'] ?? '0');
             = DecimalMath::parseScaledInt(, );
            if ( < 0) {
                throw new InvalidArgumentException("discount_amount on line {} cannot be negative.");
            }

             = (string) (['tax_amount'] ?? '0');
             = DecimalMath::parseScaledInt(, );
            if ( < 0) {
                throw new InvalidArgumentException("tax_amount on line {} cannot be negative.");
            }

             = isset(['unit']) && trim((string) ['unit']) !== ''
                ? trim((string) ['unit'])
                : null;

            [] = [
                'line_id' => ,
                'product_id' => ,
                'unit' => ,
                'ordered_quantity' => DecimalMath::formatScaledInt(, 6),
                'received_quantity' => DecimalMath::formatScaledInt(, 6),
                'negotiated_unit_price' => DecimalMath::formatScaledInt(, ),
                'discount_amount' => DecimalMath::formatScaledInt(, ),
                'tax_amount' => DecimalMath::formatScaledInt(, ),
            ];
        }

        return [
            'supplier_id' => ,
            'currency' => ,
            'lines' => ,
        ];
    }

    /**
     * @param array<string, mixed> 
     * @return array{
     *   batch_idempotency_key: string,
     *   receipts: list<array{
     *     line_id: string,
     *     warehouse_id: string,
     *     quantity: string,
     *     receipt_reference: string,
     *     idempotency_key: string
     *   }>
     * }
     */
    public function validateReceiptPayload(array ): array
    {
         = trim((string) (['batch_idempotency_key'] ?? ''));
        if ( === '') {
            throw new InvalidArgumentException('batch_idempotency_key is required.');
        }

         = ['receipts'] ?? null;
        if (!is_array() ||  === []) {
            throw new InvalidArgumentException('At least one receipt item is required.');
        }

         = [];
        foreach ( as  => ) {
            if (!is_array()) {
                throw new InvalidArgumentException("Receipt item at index {} must be an array.");
            }

             = trim((string) (['line_id'] ?? ''));
             = trim((string) (['warehouse_id'] ?? ''));
             = trim((string) (['receipt_reference'] ?? ''));
             = trim((string) (['idempotency_key'] ?? ''));

            if ( === '' ||  === '' ||  === '' ||  === '') {
                throw new InvalidArgumentException("Receipt item at index {} requires line_id, warehouse_id, receipt_reference and idempotency_key.");
            }

             = DecimalMath::parseScaledInt((string) (['quantity'] ?? ''), 6);
            if ( <= 0) {
                throw new InvalidArgumentException("Receipt quantity on line {} must be greater than zero.");
            }

            [] = [
                'line_id' => ,
                'warehouse_id' => ,
                'quantity' => DecimalMath::formatScaledInt(, 6),
                'receipt_reference' => ,
                'idempotency_key' => ,
            ];
        }

        return [
            'batch_idempotency_key' => ,
            'receipts' => ,
        ];
    }
}