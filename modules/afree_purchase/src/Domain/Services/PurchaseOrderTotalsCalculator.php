<?php

declare(strict_types=1);

namespace Afree\Purchase\Domain\Services;

use Afree\Purchase\Domain\Money\DecimalMath;

final class PurchaseOrderTotalsCalculator
{
    /**
     * @param list<array{
     *   line_id: string,
     *   product_id: string,
     *   ordered_quantity: string,
     *   received_quantity: string,
     *   negotiated_unit_price: string,
     *   discount_amount?: string,
     *   tax_amount?: string
     * }> 
     * @return array{
     *   lines: list<array<string, string>>,
     *   subtotal: string,
     *   discount_total: string,
     *   tax_total: string,
     *   grand_total: string
     * }
     */
    public function calculate(array , int  = 2): array
    {
         = [];
         = 0;
         = 0;
         = 0;
         = 0;

        foreach ( as ) {
             = ['ordered_quantity'];
             = ['received_quantity'];
             = ['negotiated_unit_price'];
             = ['discount_amount'] ?? DecimalMath::formatScaledInt(0, );
             = ['tax_amount'] ?? DecimalMath::formatScaledInt(0, );

             = DecimalMath::multiplyQuantityAndPrice(, , );
             = DecimalMath::parseScaledInt(, );
             = DecimalMath::parseScaledInt(, );
             = DecimalMath::parseScaledInt(, );
             =  -  + ;

             = DecimalMath::subtractQuantity(, , 6);

             += ;
             += ;
             += ;
             += ;

            [] = [
                'line_id' => ['line_id'],
                'product_id' => ['product_id'],
                'ordered_quantity' => DecimalMath::formatScaledInt(DecimalMath::parseScaledInt(, 6), 6),
                'received_quantity' => DecimalMath::formatScaledInt(DecimalMath::parseScaledInt(, 6), 6),
                'remaining_quantity' => ,
                'negotiated_unit_price' => DecimalMath::formatScaledInt(DecimalMath::parseScaledInt(, ), ),
                'line_gross_total' => DecimalMath::formatScaledInt(, ),
                'line_discount_total' => DecimalMath::formatScaledInt(, ),
                'line_tax_total' => DecimalMath::formatScaledInt(, ),
                'line_net_total' => DecimalMath::formatScaledInt(, ),
            ];
        }

        return [
            'lines' => ,
            'subtotal' => DecimalMath::formatScaledInt(, ),
            'discount_total' => DecimalMath::formatScaledInt(, ),
            'tax_total' => DecimalMath::formatScaledInt(, ),
            'grand_total' => DecimalMath::formatScaledInt(, ),
        ];
    }
}