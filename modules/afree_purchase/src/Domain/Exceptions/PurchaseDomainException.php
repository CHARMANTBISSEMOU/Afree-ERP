<?php

declare(strict_types=1);

namespace Afree\Purchase\Domain\Exceptions;

use RuntimeException;

final class PurchaseDomainException extends RuntimeException
{
    public static function unauthorized(string ): self
    {
        return new self("Missing required permission: {}");
    }

    public static function invalidTransition(string , string ): self
    {
        return new self("Invalid purchase order transition from {} to {}.");
    }

    public static function selfApprovalForbidden(): self
    {
        return new self('Purchase order creator cannot approve their own order.');
    }

    public static function archivedSupplierForbidden(string ): self
    {
        return new self("Supplier {} is archived and cannot be selected for a new order.");
    }

    public static function supplierNotFound(string ): self
    {
        return new self("Supplier {} was not found.");
    }

    public static function invalidReceiptQuantity(string , string , string ): self
    {
        return new self("Receipt quantity {} exceeds remaining quantity {} on line {}.");
    }

    public static function stockReceiptRejected(string , string ): self
    {
        return new self("Stock receiver rejected line {}: {}");
    }

    public static function orderNotReceivable(string ): self
    {
        return new self("Purchase order in status {} cannot accept receipts.");
    }
}