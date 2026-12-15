<?php

declare(strict_types=1);

namespace Afree\Purchase\Presentation;

use Afree\Purchase\Domain\Enums\PurchaseOrderStatus;
use Afree\Purchase\Domain\Money\DecimalMath;

final class PurchaseViewFormatter
{
    public function statusLabel(PurchaseOrderStatus|string ): string
    {
         =  instanceof PurchaseOrderStatus
            ? 
            : PurchaseOrderStatus::from();

        return match () {
            PurchaseOrderStatus::Draft => 'Brouillon',
            PurchaseOrderStatus::Submitted => 'Soumise',
            PurchaseOrderStatus::Approved => 'Approuvée',
            PurchaseOrderStatus::Open => 'Ouverte',
            PurchaseOrderStatus::PartiallyReceived => 'Partiellement reçue',
            PurchaseOrderStatus::Received => 'Reçue',
            PurchaseOrderStatus::Closed => 'Clôturée',
            PurchaseOrderStatus::Cancelled => 'Annulée',
        };
    }

    public function formatMoney(string , string  = 'XAF', int  = 2): string
    {
         = DecimalMath::parseScaledInt(, );

        return DecimalMath::formatScaledInt(, ) . ' ' . strtoupper(trim());
    }

    public function formatQuantity(string , ?string  = null): string
    {
         = DecimalMath::parseScaledInt(, 6);
         = DecimalMath::formatScaledInt(, 6);

        return ( !== null && trim() !== '')
            ?  . ' ' . trim()
            : ;
    }
}