<?php

declare(strict_types=1);

namespace Afree\Sales\Application;

use Afree\Catalog\Contracts\Services\PriceResolver;
use Afree\Catalog\Contracts\Services\ProductQuery;
use Afree\Catalog\Contracts\Services\UnitQuery;
use Afree\Sales\Domain\Quote\Money;
use Afree\Sales\Domain\Quote\PricedQuoteLine;
use Afree\Sales\Domain\Quote\QuoteCalculator;
use Afree\Sales\Domain\Quote\QuoteLineException;
use Afree\Sales\Domain\Quote\QuoteLineInput;
use DateTimeImmutable;

/**
 * Construit une ligne de devis : article actif, prix applicable, copie des données, totaux.
 * Passe uniquement par Afree\Catalog\Contracts : aucune lecture des tables catalog_.
 */
final class QuoteLinePricer
{
    public function __construct(
        private readonly ProductQuery $products,
        private readonly PriceResolver $prices,
        private readonly UnitQuery $units,
        private readonly QuoteCalculator $calculator = new QuoteCalculator(),
    ) {}

    /**
     * @param string|null $expectedCurrency devise du devis : toutes ses lignes doivent l'avoir
     *
     * @throws QuoteLineException
     */
    public function price(
        string $organizationId,
        string $productId,
        string $quantity,
        string $discountPercent,
        DateTimeImmutable $date,
        ?string $customerId = null,
        ?string $expectedCurrency = null,
    ): PricedQuoteLine {
        $product = $this->products->findActive($organizationId, $productId)
            ?? throw QuoteLineException::productUnavailable($productId);

        $price = $this->prices->resolve($organizationId, $productId, $quantity, $date, $customerId)
            ?? throw QuoteLineException::noPrice($productId);

        if ($expectedCurrency !== null && $price->currency !== $expectedCurrency) {
            throw QuoteLineException::currencyMismatch($expectedCurrency, $price->currency);
        }

        // Prix lu avec 4 décimales, puis arrondi (demi supérieur) à la plus petite unité de la devise.
        $unitPriceMinor = Money::toMinor($price->unitPriceExclTax, $price->currency);

        $totals = $this->calculator->line(new QuoteLineInput($unitPriceMinor, $quantity, $discountPercent, $price->taxRate));
        $unit = $this->units->findUnit($organizationId, $product->unitId);

        return new PricedQuoteLine(
            $product->id,
            $product->sku,
            $product->name,
            $product->type,
            $unit?->code ?? $product->unitId,
            $price->currency,
            $unitPriceMinor,
            $price->taxRate,
            $quantity,
            $discountPercent,
            $totals,
        );
    }
}
