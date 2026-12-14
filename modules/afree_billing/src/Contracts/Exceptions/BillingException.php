<?php

declare(strict_types=1);

namespace Afree\Billing\Contracts\Exceptions;

use DomainException;

final class BillingException extends DomainException
{
    public const CODE_DUPLICATE = 'billing.payment.duplicate';
    public const CODE_OVERPAYMENT = 'billing.payment.overpayment';
    public const CODE_NOT_PAYABLE = 'billing.invoice.not_payable';
    public const CODE_CURRENCY_MISMATCH = 'billing.payment.currency_mismatch';
    public const CODE_CUSTOMER_MISMATCH = 'billing.payment.customer_mismatch';
    public const CODE_INVALID = 'billing.payment.invalid';
    public const CODE_INVOICE_NOT_FOUND = 'billing.invoice.not_found';
    public const CODE_NOT_ISSUABLE = 'billing.invoice.not_issuable';

    /** @param array<string, mixed> $context */
    public function __construct(
        private readonly string $errorCode,
        string $message,
        private readonly int $httpStatus = 409,
        public readonly array $context = [],
    ) {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return $this->errorCode;
    }

    public function httpStatus(): int
    {
        return $this->httpStatus;
    }

    public static function duplicate(string $message, string $idempotencyKey, ?string $existingPaymentId = null): self
    {
        return new self(self::CODE_DUPLICATE, $message, 409, [
            'idempotency_key' => $idempotencyKey,
            'existing_payment_id' => $existingPaymentId,
        ]);
    }

    public static function overpayment(string $message, ?string $invoiceId = null, ?int $requested = null, ?int $available = null): self
    {
        return new self(self::CODE_OVERPAYMENT, $message, 409, [
            'invoice_id' => $invoiceId,
            'requested' => $requested,
            'available' => $available,
        ]);
    }

    public static function invoiceNotPayable(string $invoiceId, string $status, string $message): self
    {
        return new self(self::CODE_NOT_PAYABLE, $message, 409, [
            'invoice_id' => $invoiceId,
            'status' => $status,
        ]);
    }

    public static function currencyMismatch(string $expected, string $actual, string $message): self
    {
        return new self(self::CODE_CURRENCY_MISMATCH, $message, 422, [
            'expected_currency' => $expected,
            'actual_currency' => $actual,
        ]);
    }

    public static function customerMismatch(string $expected, string $actual, string $message): self
    {
        return new self(self::CODE_CUSTOMER_MISMATCH, $message, 422, [
            'expected_customer_id' => $expected,
            'actual_customer_id' => $actual,
        ]);
    }

    public static function invalid(string $message): self
    {
        return new self(self::CODE_INVALID, $message, 422);
    }

    public static function invoiceNotFound(string $invoiceId): self
    {
        return new self(self::CODE_INVOICE_NOT_FOUND, 'Facture introuvable.', 404, ['invoice_id' => $invoiceId]);
    }

    public static function invoiceNotIssuable(string $invoiceId, string $status, string $message): self
    {
        return new self(self::CODE_NOT_ISSUABLE, $message, 409, [
            'invoice_id' => $invoiceId,
            'status' => $status,
        ]);
    }
}
