<?php

declare(strict_types=1);

namespace Afree\Purchase\Http\Controllers;

use Afree\Purchase\Application\PurchaseOrderCsv;
use Afree\Purchase\Application\PurchaseOrderService;
use Afree\Purchase\Domain\PurchaseDomainException;
use Afree\Purchase\Infrastructure\Models\PurchaseOrder;
use Afree\Purchase\Security\PurchaseGate;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class PurchaseOrderCsvController
{
    use InteractsWithPurchaseRequests;

    private const SESSION = 'purchase_csv_preview';

    public function __construct(
        private readonly PurchaseOrderCsv $csv,
        private readonly PurchaseOrderService $orders,
        private readonly PurchaseGate $gate,
    ) {}

    protected function gate(): PurchaseGate
    {
        return $this->gate;
    }

    public function create(Request $request): View
    {
        $this->requirePermission($request, 'purchase.order.create');
        return view('purchase::orders.import', ['preview' => null, 'token' => null]);
    }

    public function template(Request $request): StreamedResponse
    {
        $this->requirePermission($request, 'purchase.order.create');
        return $this->download('modele-commandes-fournisseurs.csv', PurchaseOrderCsv::HEADERS, static function ($output): void {
            fputcsv($output, ['LOT-001', 'FOU-EXEMPLE', 'ARTICLE-EXEMPLE', '10', '2500.00', '0', 'XAF', ''], ';', '"', '', "\r\n");
        });
    }

    public function preview(Request $request): View
    {
        $this->requirePermission($request, 'purchase.order.create');
        $request->session()->forget(self::SESSION);
        $request->validate(['csv' => ['required', 'file', 'extensions:csv', 'max:512']]);

        $preview = $this->csv->parse($this->org($request), $request->file('csv')->getPathname());
        $token = null;
        if ($preview['errors'] === []) {
            $token = (string) Str::uuid();
            $request->session()->put(self::SESSION, [
                'organization' => $this->org($request), 'actor' => (int) $request->user()->id,
                'token' => $token, 'expires' => now()->addMinutes(30)->timestamp, 'groups' => $preview['groups'],
            ]);
        }

        return view('purchase::orders.import', compact('preview', 'token'));
    }

    public function confirm(Request $request): RedirectResponse
    {
        $this->requirePermission($request, 'purchase.order.create');
        $request->validate(['token' => ['required', 'uuid']]);
        $preview = $request->session()->get(self::SESSION);
        if (! is_array($preview) || $preview['token'] !== $request->input('token') || $preview['expires'] < now()->timestamp
            || $preview['organization'] !== $this->org($request) || $preview['actor'] !== (int) $request->user()->id) {
            return redirect()->route('purchase.orders.import')->withErrors(['csv' => 'Cet aperçu n’est plus disponible. Analysez à nouveau le fichier.']);
        }
        $request->session()->forget(self::SESSION);

        try {
            $this->csv->confirm($this->org($request), $preview['groups'], (int) $request->user()->id);
        } catch (PurchaseDomainException $e) {
            return redirect()->route('purchase.orders.import')->withErrors(['csv' => $e->getMessage()]);
        } catch (UniqueConstraintViolationException $e) {
            return redirect()->route('purchase.orders.import')->withErrors(['csv' => 'Une commande existe déjà ou a été créée pendant cet import. Aucune nouvelle commande n’a été ajoutée par cet envoi.']);
        }

        return redirect()->route('purchase.orders.index')->with('purchase_csv_success', count($preview['groups']));
    }

    public function export(Request $request): StreamedResponse
    {
        $this->requirePermission($request, 'purchase.order.read');
        $filters = $request->validate(PurchaseOrderController::FILTERS);
        $query = $this->orders->query($this->org($request), $filters['status'] ?? null, $filters['supplier_id'] ?? null, $filters['from'] ?? null, $filters['to'] ?? null)
            ->with('lines');

        return $this->download('commandes-fournisseurs.csv', [
            'reference_commande', 'reference_import', 'fournisseur', 'date_creation', 'statut', 'devise', 'date_livraison_prevue',
            'ligne', 'reference_article', 'article', 'unite', 'quantite_commandee', 'quantite_recue', 'quantite_restante',
            'prix_unitaire_ht', 'taux_taxe', 'total_ligne_ht', 'total_ligne_ttc',
        ], static function ($output) use ($query): void {
            foreach ($query->lazy(200) as $order) {
                /** @var PurchaseOrder $order */
                foreach ($order->lines as $line) {
                    $fields = [
                        $order->reference, $order->csv_import_key, $order->supplier_name_snapshot,
                        $order->created_at?->toDateString(), __('purchase::purchase.status_'.$order->status->value),
                        $order->currency, $order->expected_delivery_date?->toDateString(), $line->line_number,
                        $line->product_sku_snapshot, $line->product_name_snapshot, $line->unit_code,
                        $line->ordered_qty, $line->received_qty, $line->remaining_qty, $line->negotiated_unit_price,
                        $line->tax_rate, $line->line_total_excl_tax, $line->line_total_incl_tax,
                    ];
                    fputcsv($output, array_map(self::spreadsheetCell(...), $fields), ';', '"', '', "\r\n");
                }
            }
        });
    }

    private function download(string $filename, array $header, callable $writeRows): StreamedResponse
    {
        return response()->streamDownload(static function () use ($header, $writeRows): void {
            $output = fopen('php://output', 'wb');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, $header, ';', '"', '', "\r\n");
            $writeRows($output);
            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    private static function spreadsheetCell(mixed $value): string
    {
        $cell = (string) $value;
        return preg_match('/^(?:\s*[=+\-@]|[\t\r\n])/u', $cell) === 1 ? "'".$cell : $cell;
    }
}
