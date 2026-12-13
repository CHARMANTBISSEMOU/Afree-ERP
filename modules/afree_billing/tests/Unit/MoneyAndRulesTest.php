<?php

declare(strict_types=1);

namespace Afree\Billing\Tests\Unit;

use Afree\Billing\Contracts\Exceptions\InvalidPaymentException;
use Afree\Billing\Domain\Money;
use Afree\Billing\Domain\Payment\InvoiceStatus;
use Afree\Billing\Domain\Payment\PaymentMethodCode;
use PHPUnit\Framework\TestCase;

final class MoneyAndRulesTest extends TestCase
{
    public function test_parses_and_formats_exact_minor_units_without_floats(): void
    {
        self::assertSame(50000, Money::parseToMinorUnits('50 000', 'XAF'));
        self::assertSame(20000, Money::parseToMinorUnits(20000, 'XAF'));
        self::assertSame('20 000 FCFA', Money::format(20000, 'XAF'));
        self::assertSame('50000', Money::toDecimalString(50000, 'XAF'));

        self::assertSame(12550, Money::parseToMinorUnits('125,50', 'EUR'));
        self::assertSame(12550, Money::parseToMinorUnits('125.5', 'EUR'));
        self::assertSame('125,50 €', Money::format(12550, 'EUR'));
        self::assertSame('125.50', Money::toDecimalString(12550, 'EUR'));
    }

    public function test_rejects_excess_decimals_and_unknown_currencies(): void
    {
        try {
            Money::parseToMinorUnits('100.50', 'XAF');
            self::fail('Expected InvalidPaymentException for XAF decimals');
        } catch (InvalidPaymentException $e) {
            self::assertSame('billing.payment.invalid', $e->errorCode());
        }

        $this->expectException(InvalidPaymentException::class);
        Money::parseToMinorUnits('100', 'ZZZ');
    }

    public function test_invoice_status_transitions_from_amounts(): void
    {
        self::assertSame(InvoiceStatus::Issued, InvoiceStatus::resolveForAmounts(50000, 0));
        self::assertSame(InvoiceStatus::PartiallyPaid, InvoiceStatus::resolveForAmounts(50000, 20000));
        self::assertSame(InvoiceStatus::Paid, InvoiceStatus::resolveForAmounts(50000, 50000));
        self::assertSame(InvoiceStatus::Paid, InvoiceStatus::resolveForAmounts(50000, 40000, 10000));
    }

    public function test_payment_method_reference_requirements(): void
    {
        self::assertFalse(PaymentMethodCode::Cash->requiresReference());
        self::assertTrue(PaymentMethodCode::BankTransfer->requiresReference());
        self::assertTrue(PaymentMethodCode::Check->requiresReference());
        self::assertTrue(PaymentMethodCode::MobileMoney->requiresReference());
    }
}
