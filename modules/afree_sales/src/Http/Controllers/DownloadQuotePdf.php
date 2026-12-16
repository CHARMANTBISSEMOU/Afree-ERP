<?php

declare(strict_types=1);

namespace Afree\Sales\Http\Controllers;

use Afree\Base\Documents\MonochromePdf;
use Afree\Organisation\Contracts\Services\OrganizationProfileQuery;
use Afree\Sales\Application\ManageQuotes;
use Afree\Sales\Contracts\Exceptions\SalesException;
use DateTimeImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

final readonly class DownloadQuotePdf
{
    public function __construct(private ManageQuotes $quotes, private MonochromePdf $pdf) {}

    public function __invoke(Request $request, string $quoteId): Response
    {
        $org = $request->attributes->get('organization_id');
        abort_unless(is_string($org), 403);

        // Take the same lock as the draft edit so heading, lines and totals are coherent.
        [$quote, $lines] = DB::transaction(function () use ($org, $quoteId): array {
            try {
                $quote = $this->quotes->find($org, $quoteId, true);
            } catch (SalesException $error) {
                abort(404, $error->getMessage());
            }

            return [$quote, DB::table('sales_quote_lines')->where('organization_id', $org)
                ->where('quote_id', $quoteId)->orderBy('position')->get()];
        });

        $profiles = app()->bound(OrganizationProfileQuery::class) ? app(OrganizationProfileQuery::class) : null;
        $profile = $profiles?->findByOrganization($org);
        $logo = $profiles?->logoFor($org);
        $address = json_decode((string) $quote->billing_address_snapshot, true);
        $address = is_array($address) ? implode(', ', array_filter(array_intersect_key($address,
            array_flip(['line1', 'line2', 'city', 'region', 'postal_code', 'country'])), 'is_string')) : '';
        $issuerAddress = trim((string) $profile?->address) ?: implode(', ', array_filter([$profile?->city, $profile?->country]));
        $issuerContact = implode('  /  ', array_filter([$profile?->email, $profile?->phone]));
        $currency = $quote->currency;
        $amount = fn (mixed $n): string => $this->decimal((string) $n, in_array($currency, ['XAF', 'XOF'], true) ? 0 : 2).' '.$currency;
        $rows = $lines->map(fn (object $line): array => [
            $line->label_snapshot.' ('.$line->sku_snapshot.')',
            $this->decimal((string) $line->quantity).' '.$line->unit_snapshot,
            $this->decimal((string) $line->unit_price_snapshot, in_array($currency, ['XAF', 'XOF'], true) ? 0 : 2),
            $this->decimal((string) $line->discount_percent).' %',
            $amount($line->line_total),
        ])->all();
        $heading = [
            'Devis '.$quote->number,
            'Émis le '.(new DateTimeImmutable($quote->issued_on))->format('d/m/Y')
                .'   |   Valable jusqu’au '.(new DateTimeImmutable($quote->valid_until))->format('d/m/Y'),
            '',
            'Émetteur : '.($profile?->legalName ?: 'Organisation'),
        ];
        if ($issuerAddress !== '') {
            $heading[] = $issuerAddress;
        }
        if ($profile?->taxId) {
            $heading[] = 'Identifiant fiscal : '.$profile->taxId;
        }
        if ($issuerContact !== '') {
            $heading[] = $issuerContact;
        }
        $heading[] = '';
        $heading[] = 'Client : '.$quote->customer_name;
        if ($address !== '') {
            $heading[] = $address;
        }
        if ($quote->customer_tax_id) {
            $heading[] = 'Identifiant fiscal du client : '.$quote->customer_tax_id;
        }
        $footer = [
            'Total HT : '.$amount($quote->subtotal),
            'Taxes : '.$amount($quote->tax_total),
            'TOTAL TTC : '.$amount($quote->total),
        ];
        if ($quote->payment_term_days !== null) {
            $footer[] = 'Délai de paiement : '.(int) $quote->payment_term_days.' jour(s).';
        }
        if ($quote->notes) {
            $footer[] = 'Notes : '.$quote->notes;
        }
        $pdf = $this->pdf->render($heading, $logo?->bytes, $logo?->mimeType, [
            'headers' => ['Article / référence', 'Quantité', 'P.U. HT', 'Remise', 'Total TTC'],
            'rows' => $rows, 'widths' => [40, 15, 14, 12, 19],
        ], $footer);
        $filename = preg_replace('/[^a-zA-Z0-9_-]/', '-', $quote->number);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function decimal(string $value, ?int $scale = null): string
    {
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        $whole = preg_replace('/\B(?=(\d{3})+(?!\d))/', ' ', $whole) ?? $whole;
        $fraction = $scale === null ? rtrim($fraction, '0') : substr(str_pad($fraction, $scale, '0'), 0, $scale);

        return $whole.($fraction === '' ? '' : ','.$fraction);
    }
}
