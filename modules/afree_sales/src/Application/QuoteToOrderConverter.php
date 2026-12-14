<?php
declare(strict_types=1);

namespace Afree\Sales\Application;

use Afree\Sales\Contracts\Dto\BillingStatus;
use Afree\Sales\Contracts\Dto\LineData;
use Afree\Sales\Contracts\Dto\OrderData;
use Afree\Sales\Contracts\Dto\OrderStatus;
use Afree\Sales\Contracts\Dto\QuoteData;
use Afree\Sales\Contracts\Dto\QuoteStatus;
use Afree\Sales\Contracts\Exceptions\SalesException;

final class QuoteToOrderConverter
{
    /**
     * Convertit un devis accepté en commande brouillon.
     * Idempotent : si $existingOrder est donnée, on la retourne telle quelle.
     *
     * @throws SalesException sales.conflict si le devis ne peut pas être converti.
     */
    public static function convert(
        QuoteData $quote,
        string $orderId,
        string $orderNumber,
        ?OrderData $existingOrder = null,
    ): OrderData {
        // Rejeu : une seule commande par devis.
        if ($existingOrder !== null) {
            return $existingOrder;
        }

        if ($quote->status === QuoteStatus::Refused) {
            throw SalesException::conflict('Un devis refusé ne peut pas être converti en commande.');
        }

        if ($quote->status === QuoteStatus::Expired) {
            throw SalesException::conflict('Un devis expiré ne peut pas être converti en commande.');
        }

        if ($quote->status !== QuoteStatus::Accepted) {
            throw SalesException::conflict('Seul un devis accepté peut être converti en commande.');
        }

        // Devis accepté mais date de validité dépassée.
        if ($quote->validUntil !== '' && $quote->validUntil < date('Y-m-d')) {
            throw SalesException::conflict('Ce devis accepté a dépassé sa date de validité.');
        }

        $delivered = [];
        foreach ($quote->lines as $line) {
            /** @var LineData $line */
            $delivered[$line->lineId] = '0.000';
        }

        return new OrderData(
            id: $orderId,
            organizationId: $quote->organizationId,
            number: $orderNumber,
            customerId: $quote->customerId,
            quoteId: $quote->id,
            status: OrderStatus::Draft,
            billingStatus: BillingStatus::NotInvoiced,
            currency: $quote->currency,
            totalExclTax: $quote->totalExclTax,
            totalTax: $quote->totalTax,
            totalInclTax: $quote->totalInclTax,
            lines: $quote->lines,
            deliveredQuantities: $delivered,
        );
    }
}
