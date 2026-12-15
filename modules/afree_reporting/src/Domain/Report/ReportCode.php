<?php

declare(strict_types=1);

namespace Afree\Reporting\Domain\Report;

/**
 * Codes des rapports prédéfinis du Lot D (cahier des charges §3).
 *
 * Concepts POO / PHP utilisés :
 * - Backed Enum (enum ReportCode: string) : limite les valeurs possibles aux seuls rapports validés.
 */
enum ReportCode: string
{
    case Sales = 'sales';
    case InvoicesPayments = 'invoices_payments';

    public static function fromInput(string $value): self
    {
        return self::tryFrom(trim($value))
            ?? throw new ReportRuleViolation('reporting.unknown_report', 'code', 404);
    }

    public function labelKey(): string
    {
        return match ($this) {
            self::Sales => 'reporting::reporting.reports.sales.title',
            self::InvoicesPayments => 'reporting::reporting.reports.invoices_payments.title',
        };
    }

    public function descriptionKey(): string
    {
        return match ($this) {
            self::Sales => 'reporting::reporting.reports.sales.description',
            self::InvoicesPayments => 'reporting::reporting.reports.invoices_payments.description',
        };
    }
}
