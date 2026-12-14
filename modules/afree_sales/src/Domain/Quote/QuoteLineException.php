<?php

declare(strict_types=1);

namespace Afree\Sales\Domain\Quote;

use DomainException;

final class QuoteLineException extends DomainException
{
    public const PRODUCT_UNAVAILABLE = 'sales.quote.product_unavailable';
    public const NO_PRICE = 'sales.quote.no_price';
    public const CURRENCY_MISMATCH = 'sales.quote.currency_mismatch';

    public function __construct(public readonly string $errorCode, string $message)
    {
        parent::__construct($message);
    }

    public static function productUnavailable(string $productId): self
    {
        return new self(self::PRODUCT_UNAVAILABLE, 'Article introuvable ou archivé : '.$productId);
    }

    public static function noPrice(string $productId): self
    {
        return new self(self::NO_PRICE, 'Aucun prix applicable pour l\'article '.$productId);
    }

    public static function currencyMismatch(string $expected, string $found): self
    {
        return new self(self::CURRENCY_MISMATCH, sprintf('Devise %s attendue, %s reçue.', $expected, $found));
    }
}
