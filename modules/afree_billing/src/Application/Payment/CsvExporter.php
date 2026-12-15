<?php

declare(strict_types=1);

namespace Afree\Billing\Application\Payment;

use Afree\Billing\Contracts\Dto\PaymentSummary;
use Afree\Billing\Contracts\Dto\ReceivableSummary;
use Afree\Billing\Domain\Money;
use Illuminate\Http\Response;
use RuntimeException;

/** Construit un export CSV UTF-8 compatible Excel et protégé contre l'injection de formules tableur. */
final class CsvExporter
{
    /**
     * @param  iterable<PaymentSummary>  $payments
     */
    public static function exportPayments(iterable $payments, string $filename = 'paiements-clients.csv'): Response
    {
        $rows = [];
        foreach ($payments as $summary) {
            $invoices = implode(', ', array_map(
                static fn ($alloc): string => $alloc->invoiceNumber,
                $summary->allocations,
            ));

            $rows[] = [
                $summary->paymentDate,
                $summary->customerName,
                $summary->customerReference ?? '',
                $summary->methodLabel,
                $summary->reference ?? '',
                Money::toDecimalString($summary->amount, $summary->currency),
                Money::toDecimalString($summary->allocatedAmount, $summary->currency),
                Money::toDecimalString($summary->unallocatedAmount, $summary->currency),
                $summary->currency,
                $invoices,
                $summary->id,
            ];
        }

        return self::response(
            $filename,
            ['Date', 'Client', 'Référence client', 'Méthode', 'Référence justificatif', 'Montant', 'Imputé', 'Reste à affecter', 'Devise', 'Factures', 'Identifiant'],
            $rows,
        );
    }

    /**
     * @param  list<ReceivableSummary>  $receivables
     */
    public static function exportReceivables(array $receivables, string $filename = 'impayes-clients.csv'): Response
    {
        $rows = array_map(static fn (ReceivableSummary $item): array => [
            $item->invoiceNumber,
            $item->customerName,
            $item->status,
            $item->issueDate ?? '',
            $item->dueDate ?? '',
            $item->isOverdue ? 'Oui' : 'Non',
            $item->daysOverdue,
            Money::toDecimalString($item->totalAmount, $item->currency),
            Money::toDecimalString($item->paidAmount, $item->currency),
            Money::toDecimalString($item->balanceAmount, $item->currency),
            $item->currency,
        ], $receivables);

        return self::response(
            $filename,
            ['Facture', 'Client', 'État', 'Date facture', 'Échéance', 'En retard', 'Jours de retard', 'Total', 'Payé', 'Solde dû', 'Devise'],
            $rows,
        );
    }

    /**
     * @param  list<string>  $headers
     * @param  list<list<string|int|float|null>>  $rows
     */
    public static function build(array $headers, array $rows, string $delimiter = ','): string
    {
        $handle = fopen('php://temp', 'r+b');
        if ($handle === false) {
            throw new RuntimeException('Impossible d’ouvrir le flux mémoire CSV.');
        }

        fwrite($handle, "\xEF\xBB\xBF");
        self::writeRow($handle, $headers, $delimiter);
        foreach ($rows as $row) {
            self::writeRow($handle, $row, $delimiter);
        }

        rewind($handle);
        $content = stream_get_contents($handle);
        fclose($handle);

        return $content === false ? '' : $content;
    }

    /**
     * @param  list<string>  $headers
     * @param  list<list<string|int|float|null>>  $rows
     */
    public static function response(string $filename, array $headers, array $rows): Response
    {
        $safeFilename = preg_replace('/[^A-Za-z0-9._-]/', '_', $filename) ?: 'export.csv';

        return response(self::build($headers, $rows), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$safeFilename.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * @param  resource  $handle
     * @param  list<string|int|float|null>  $cells
     */
    private static function writeRow($handle, array $cells, string $delimiter): void
    {
        $sanitized = array_map(
            static fn (string|int|float|null $cell): string => self::neutralizeFormula((string) ($cell ?? '')),
            $cells,
        );

        fputcsv($handle, $sanitized, $delimiter, '"', '');
    }

    private static function neutralizeFormula(string $value): string
    {
        if ($value === '') {
            return '';
        }

        if (preg_match('/^[\t\r ]*[=+\-@]|^[\t\r]/', $value) === 1) {
            return "'".$value;
        }

        return $value;
    }
}
