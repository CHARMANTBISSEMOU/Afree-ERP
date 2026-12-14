<?php

declare(strict_types=1);

namespace Afree\Billing\Application\Invoice;

use Afree\Billing\Contracts\Exceptions\BillingException;
use Afree\Billing\Domain\Money;
use Afree\Billing\Infrastructure\Models\BillingInvoice;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\DB;

/**
 * Génère le PDF d'une facture ÉMISE (numéro définitif, client figé à l'émission).
 *
 * - Une facture d'une autre entreprise est introuvable (isolation).
 * - Un brouillon n'a pas de numéro : pas de PDF.
 */
final class InvoicePdfRenderer
{
    /** @return array{content: string, filename: string} */
    public function render(string $organizationId, string $invoiceId): array
    {
        /** @var BillingInvoice|null $invoice */
        $invoice = BillingInvoice::query()
            ->where('organization_id', $organizationId)
            ->where('id', $invoiceId)
            ->first();

        if ($invoice === null) {
            throw BillingException::invoiceNotFound($invoiceId);
        }

        if ($invoice->number === null || $invoice->status === 'draft') {
            throw BillingException::invalid('Seule une facture émise peut être téléchargée en PDF.');
        }

        $lines = DB::table('billing_invoice_lines')
            ->where('organization_id', $organizationId)
            ->where('invoice_id', $invoice->id)
            ->orderBy('position')
            ->get();

        $dompdf = new Dompdf($this->options());
        $dompdf->loadHtml($this->html($invoice, $lines->all()), 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        $safeNumber = preg_replace('/[^A-Za-z0-9_-]/', '-', (string) $invoice->number);

        return [
            'content' => $dompdf->output(),
            'filename' => $safeNumber.'.pdf',
        ];
    }

    private function options(): Options
    {
        $options = new Options();
        $options->set('defaultFont', 'DejaVu Sans'); // accents français et symbole €
        $options->set('isRemoteEnabled', false);

        return $options;
    }

    /** @param list<object> $lines */
    private function html(BillingInvoice $invoice, array $lines): string
    {
        $e = static fn (mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $currency = (string) $invoice->currency;
        $money = static fn (int $amount): string => Money::format($amount, $currency);

        $rows = '';
        foreach ($lines as $line) {
            $qty = (string) $line->quantity;
            if (str_contains($qty, '.')) {
                $qty = rtrim(rtrim($qty, '0'), '.');
            }

            $rows .= '<tr>'
                .'<td>'.$e($line->label).'</td>'
                .'<td class="r">'.$e($qty).'</td>'
                .'<td class="r">'.$e($money((int) $line->unit_price)).'</td>'
                .'<td class="r">'.$e($money((int) $line->tax_amount)).'</td>'
                .'<td class="r">'.$e($money((int) $line->total_amount)).'</td>'
                .'</tr>';
        }

        $customerAddress = $invoice->customer_address !== null
            ? nl2br($e($invoice->customer_address))
            : '';
        $taxId = $invoice->customer_tax_id !== null
            ? '<br>N° contribuable : '.$e($invoice->customer_tax_id)
            : '';

        $issueDate = $invoice->issue_date?->format('d/m/Y') ?? '';
        $dueDate = $invoice->due_date?->format('d/m/Y') ?? '';

        return '<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8"><style>
            body { font-family: "DejaVu Sans", sans-serif; font-size: 12px; color: #222; }
            h1 { font-size: 22px; margin: 0 0 4px 0; }
            .meta { margin-bottom: 24px; color: #555; }
            .client { margin: 16px 0 24px 0; padding: 10px; border: 1px solid #ccc; }
            table { width: 100%; border-collapse: collapse; }
            th { background: #eee; text-align: left; padding: 6px; border-bottom: 1px solid #999; }
            td { padding: 6px; border-bottom: 1px solid #ddd; }
            .r { text-align: right; }
            .totals { width: 45%; margin-left: 55%; margin-top: 16px; }
            .totals td { border: none; padding: 3px 6px; }
            .grand td { font-weight: bold; font-size: 14px; border-top: 2px solid #222; }
        </style></head><body>'
            .'<h1>Facture '.$e($invoice->number).'</h1>'
            .'<div class="meta">Date : '.$e($issueDate).' &nbsp;|&nbsp; Échéance : '.$e($dueDate).'</div>'
            .'<div class="client"><strong>Client</strong><br>'.$e($invoice->customer_name).'<br>'.$customerAddress.$taxId.'</div>'
            .'<table><thead><tr><th>Désignation</th><th class="r">Qté</th><th class="r">Prix unitaire</th><th class="r">Taxe</th><th class="r">Total</th></tr></thead>'
            .'<tbody>'.$rows.'</tbody></table>'
            .'<table class="totals">'
            .'<tr><td>Sous-total</td><td class="r">'.$e($money((int) $invoice->subtotal_amount)).'</td></tr>'
            .'<tr><td>Taxes</td><td class="r">'.$e($money((int) $invoice->tax_amount)).'</td></tr>'
            .'<tr class="grand"><td>Total</td><td class="r">'.$e($money((int) $invoice->total_amount)).'</td></tr>'
            .'</table>'
            .'</body></html>';
    }
}
