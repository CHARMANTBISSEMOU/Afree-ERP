<?php

declare(strict_types=1);

namespace Afree\Sales\Http\Controllers;

use Afree\Base\Documents\MonochromePdf;
use Afree\Base\Modules\ModuleLifecycle;
use Afree\Base\Tenancy\OrganizationContext;
use Afree\Billing\Contracts\Services\InvoiceQuery;
use Afree\Organisation\Contracts\Services\OrganizationProfileQuery;
use Afree\Sales\Application\Services\CreateDeliveryService;
use Afree\Sales\Contracts\Exceptions\SalesException;
use Afree\Sales\Contracts\Services\OrderQuery;
use DateTimeImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class DeliveryController
{
    public function __construct(
        private readonly OrderQuery $orders,
        private readonly CreateDeliveryService $creator,
        private readonly OrganizationContext $organizationContext,
    ) {
    }

    public function index(Request $request)
    {
        $organizationId = $request->attributes->get('organization_id');
        abort_unless(is_string($organizationId), 403);

        $deliveries = DB::table('sales_delivery_notes')
            ->where('organization_id', $organizationId)
            ->orderByDesc('delivered_at')
            ->orderByDesc('created_at')
            ->paginate(20);

        $pendingOrders = $this->organizationContext->permits((int) $request->user()->id, $organizationId, 'sales.delivery.create')
            ? DB::table('sales_orders')->where('organization_id', $organizationId)
                ->whereIn('status', ['validated', 'partially_delivered'])
                ->orderByDesc('created_at')->orderBy('id')
                ->paginate(20, ['id', 'number', 'customer_name'], 'commandes')
            : null;

        return view('sales::deliveries.index', compact('deliveries', 'pendingOrders'));
    }

    public function show(Request $request, string $deliveryId, ModuleLifecycle $modules)
    {
        $organizationId = $request->attributes->get('organization_id');
        abort_unless(is_string($organizationId), 403);

        [$delivery, $lines, $sourceOrder] = $this->storedDelivery($organizationId, $deliveryId);

        $invoice = null;
        if (Route::has('billing.invoices.show')
            && $this->organizationContext->permits((int) $request->user()->id, $organizationId, 'billing.invoice.read')
            && ($modules->entries($organizationId)['afree_billing']['state'] ?? null) === 'active'
            && app()->bound(InvoiceQuery::class)
        ) {
            $invoice = app(InvoiceQuery::class)->findByDelivery($organizationId, $deliveryId);
        }

        return view('sales::deliveries.show', compact('delivery', 'lines', 'invoice', 'sourceOrder'));
    }

    public function pdf(Request $request, string $deliveryId, MonochromePdf $pdf): Response
    {
        $organizationId = $request->attributes->get('organization_id');
        abort_unless(is_string($organizationId), 403);
        [$delivery, $lines, $sourceOrder] = $this->storedDelivery($organizationId, $deliveryId);

        $profiles = app()->bound(OrganizationProfileQuery::class) ? app(OrganizationProfileQuery::class) : null;
        $profile = $profiles?->findByOrganization($organizationId);
        $logo = $profiles?->logoFor($organizationId);
        $issuerAddress = trim((string) $profile?->address) ?: implode(', ', array_filter([$profile?->city, $profile?->country]));

        $head = [
            'Bon de livraison',
            'N° '.$delivery->delivery_number,
            'Date de livraison : '.(new DateTimeImmutable($delivery->delivered_at))->format('d/m/Y'),
            '',
            'Expéditeur : '.($profile?->legalName ?: 'Organisation'),
        ];
        if ($issuerAddress !== '') {
            $head[] = $issuerAddress;
        }
        if ($sourceOrder !== null) {
            $head[] = '';
            $head[] = 'Client : '.$sourceOrder->customer_name;
            $head[] = 'Commande : '.$sourceOrder->number;
        }
        $head[] = '';
        $head[] = $lines->isEmpty() ? 'Aucun article enregistré sur ce bon.' : 'Articles livrés sur ce bon';
        $table = $lines->isEmpty() ? null : [
            'headers' => ['Référence', 'Désignation', 'Unité', 'Quantité livrée'],
            'rows' => $lines->map(static function (object $line): array {
                [$whole, $fraction] = array_pad(explode('.', (string) $line->quantity, 2), 2, '');
                $whole = preg_replace('/\B(?=(\d{3})+(?!\d))/', ' ', $whole) ?? $whole;
                $fraction = rtrim($fraction, '0');

                return [$line->sku, $line->label, $line->unit, $whole.($fraction === '' ? '' : ','.$fraction)];
            })->all(),
            'widths' => [23, 48, 12, 17],
        ];
        $footer = [];
        if ($delivery->notes) {
            $footer[] = 'Notes de livraison : '.$delivery->notes;
            $footer[] = '';
        }
        $footer[] = 'Remis par : _________________________    Reçu par : _________________________';
        $footer[] = '';
        $footer[] = 'Signature du livreur : _________________    Signature du client : _________________';

        $name = preg_replace('/[^a-zA-Z0-9_-]/', '-', $delivery->delivery_number);

        return response($pdf->render($head, $logo?->bytes, $logo?->mimeType, $table, $footer), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$name.'.pdf"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** @return array{object, \Illuminate\Support\Collection<int, object>, ?object} */
    private function storedDelivery(string $organizationId, string $deliveryId): array
    {
        $delivery = DB::table('sales_delivery_notes')
            ->where('organization_id', $organizationId)
            ->where('id', $deliveryId)
            ->first();

        abort_unless($delivery !== null, 404);

        $lines = DB::table('sales_delivery_lines')
            ->where('organization_id', $organizationId)
            ->where('delivery_note_id', $deliveryId)
            ->orderBy('label')->orderBy('id')
            ->get();

        $sourceOrder = DB::table('sales_orders')->where('organization_id', $organizationId)
            ->where('id', $delivery->order_id)->first(['id', 'number', 'customer_name']);

        return [$delivery, $lines, $sourceOrder];
    }

    public function create(Request $request, string $orderId)
    {
        $organizationId = $request->attributes->get('organization_id');
        abort_unless(is_string($organizationId), 403);

        try {
            $order = $this->orders->find($organizationId, $orderId);
        } catch (SalesException $e) {
            abort(404, $e->getMessage());
        }

        abort_unless(
            $order->organizationId === $organizationId && $order->id === $orderId,
            404
        );

        $delivered = $this->recordedQuantities($organizationId, $orderId);
        $lines = [];

        foreach ($order->lines as $line) {
            $alreadyDelivered = $delivered[$line->lineId] ?? '0';

            $lines[] = (object) [
                'line' => $line,
                'delivered' => $alreadyDelivered,
                'remaining' => $this->subtractDecimal(
                    $line->quantity,
                    $alreadyDelivered
                ),
            ];
        }

        $idempotencyKey = (string) Str::uuid();

        return view(
            'sales::deliveries.create',
            compact('order', 'lines', 'idempotencyKey')
        );
    }

    public function store(Request $request, string $orderId)
    {
        $organizationId = $request->attributes->get('organization_id');
        abort_unless(is_string($organizationId), 403);

        $validated = $request->validate([
            'quantities' => ['required', 'array', 'min:1'],
            'quantities.*' => ['nullable', 'regex:/^\d+(\.\d{1,4})?$/'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'idempotency_key' => ['required', 'string', 'max:120'],
        ]);

        $quantities = array_filter(
            $validated['quantities'],
            static fn ($quantity): bool => $quantity !== null && $quantity !== ''
        );

        if ($quantities === []) {
            throw ValidationException::withMessages([
                'quantities' => 'Saisissez au moins une quantité à livrer.',
            ]);
        }

        try {
            $delivery = $this->creator->create(
                $organizationId,
                $orderId,
                array_map('strval', $quantities),
                $validated['notes'] ?? null,
                $validated['idempotency_key'],
                (int) $request->user()->id,
            );
        } catch (SalesException $e) {
            abort_if($e->errorCode === 'sales.not_found', 404, $e->getMessage());
            throw ValidationException::withMessages(['quantities' => $e->getMessage()]);
        }

        return redirect()
            ->route('sales.deliveries.show', $delivery->id)
            ->with('success', 'Bon de livraison créé avec succès.');
    }

    private function recordedQuantities(string $organizationId, string $orderId): array
    {
        return DB::table('sales_delivery_lines as lines')
            ->join('sales_delivery_notes as notes', function ($join): void {
                $join->on('notes.id', '=', 'lines.delivery_note_id')
                    ->on('notes.organization_id', '=', 'lines.organization_id');
            })
            ->where('notes.organization_id', $organizationId)
            ->where('notes.order_id', $orderId)
            ->select('lines.order_line_id as line_id')
            ->selectRaw('SUM(lines.quantity) as delivered_quantity')
            ->groupBy('lines.order_line_id')
            ->pluck('delivered_quantity', 'line_id')
            ->map(static fn ($quantity): string => (string) $quantity)
            ->all();
    }

    private function subtractDecimal(string $a, string $b): string
    {
        $left = str_split($this->toInteger($a));
        $right = str_split($this->toInteger($b));
        $borrow = 0;
        $result = [];

        while ($left !== []) {
            $x = (int) array_pop($left);
            $y = $right !== [] ? (int) array_pop($right) : 0;
            $digit = $x - $y - $borrow;
            $borrow = 0;

            if ($digit < 0) {
                $digit += 10;
                $borrow = 1;
            }

            array_unshift($result, (string) $digit);
        }

        $digits = str_pad(ltrim(implode('', $result), '0'), 5, '0', STR_PAD_LEFT);
        $whole = substr($digits, 0, -4);
        $fraction = rtrim(substr($digits, -4), '0');

        return $fraction === '' ? $whole : $whole.'.'.$fraction;
    }

    private function toInteger(string $value): string
    {
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        $digits = ltrim($whole.str_pad($fraction, 4, '0'), '0');

        return $digits === '' ? '0' : $digits;
    }
}
