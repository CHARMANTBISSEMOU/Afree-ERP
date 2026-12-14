<?php
declare(strict_types=1);

namespace Afree\Sales\Http\Controllers;

use Afree\Sales\Application\OrderTransitionService;
use Afree\Sales\Application\QuoteToOrderConverter;
use Afree\Sales\Contracts\Dto\OrderStatus;
use Afree\Sales\Contracts\Dto\QuoteData;
use Afree\Sales\Contracts\Dto\QuoteStatus;
use Afree\Sales\Contracts\Exceptions\SalesException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class OrderController
{
    private function orgId(Request $request): string
    {
        // Entreprise active posée par RequireActiveOrganization.
        return (string) ($request->attributes->get('organization_id')
            ?? $request->user()?->organization_id
            ?? abort(403, 'Entreprise active introuvable.'));
    }

    public function index(Request $request): JsonResponse
    {
        $org = $this->orgId($request);

        $orders = DB::table('sales_orders')
            ->where('organization_id', $org)
            ->when($request->query('status'), fn ($q, $status) => $q->where('status', $status))
            ->when($request->query('customer_id'), fn ($q, $cid) => $q->where('customer_id', $cid))
            ->orderByDesc('created_at')
            ->limit(50)
            ->get();

        return response()->json(['data' => $orders]);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $order = DB::table('sales_orders')
            ->where('organization_id', $this->orgId($request))
            ->where('id', $id)
            ->first() ?? throw SalesException::notFound();

        $order->lines = DB::table('sales_order_lines')
            ->where('organization_id', $order->organization_id)
            ->where('order_id', $order->id)
            ->orderBy('position')
            ->get();

        return response()->json(['data' => $order]);
    }

    public function convert(Request $request, string $quoteId): JsonResponse
    {
        $org = $this->orgId($request);

        return DB::transaction(function () use ($org, $quoteId) {
            // 1. Rejeu : une commande existe déjà pour ce devis ?
            $existing = DB::table('sales_orders')
                ->where('organization_id', $org)
                ->where('quote_id', $quoteId)
                ->first();

            if ($existing !== null) {
                return response()->json(['data' => $existing], 200);
            }

            // 2. Lire le devis.
            $quoteRow = DB::table('sales_quotes')
                ->where('organization_id', $org)
                ->where('id', $quoteId)
                ->first() ?? throw SalesException::notFound();

            $lines = DB::table('sales_quote_lines')
                ->where('organization_id', $org)
                ->where('quote_id', $quoteId)
                ->orderBy('position')
                ->get();

            // 3. Valider via ton service (statut, validité).
            // On reconstruit un QuoteData minimal pour la validation.
            // La copie complète des lignes passe par le Membre 1 : on reprend
            // ici les totaux du devis, sans recalculer.
            if ($quoteRow->status === QuoteStatus::Refused->value
                || $quoteRow->status === QuoteStatus::Expired->value) {
                throw SalesException::conflict('Un devis refusé ou expiré ne peut pas être converti.');
            }
            if ($quoteRow->status !== QuoteStatus::Accepted->value) {
                throw SalesException::conflict('Seul un devis accepté peut être converti.');
            }
            if (!empty($quoteRow->valid_until) && $quoteRow->valid_until < date('Y-m-d')) {
                throw SalesException::conflict('Ce devis a dépassé sa date de validité.');
            }

            // 4. Créer la commande en brouillon.
            $orderId = (string) Str::uuid();
            DB::table('sales_orders')->insert([
                'id' => $orderId,
                'organization_id' => $org,
                'number' => 'CMD-' . substr($orderId, 0, 8),
                'quote_id' => $quoteId,
                'customer_id' => $quoteRow->customer_id,
                'customer_name' => $quoteRow->customer_name ?? '',
                'status' => OrderStatus::Draft->value,
                'currency' => $quoteRow->currency,
                'subtotal' => $quoteRow->subtotal ?? $quoteRow->total_excl_tax ?? 0,
                'total_excl_tax' => $quoteRow->total_excl_tax ?? $quoteRow->subtotal ?? 0,
                'tax_total' => $quoteRow->tax_total ?? 0,
                'total_incl_tax' => $quoteRow->total_incl_tax ?? 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // Copie des lignes avec instantanés.
            foreach ($lines as $i => $line) {
                DB::table('sales_order_lines')->insert([
                    'id' => (string) Str::uuid(),
                    'organization_id' => $org,
                    'order_id' => $orderId,
                    'quote_line_id' => $line->id,
                    'position' => $line->position ?? $i,
                    'product_id' => $line->product_id,
                    'sku' => $line->sku,
                    'label' => $line->label,
                    'type' => $line->type ?? 'product',
                    'unit_code' => $line->unit_code ?? $line->unit ?? '',
                    'quantity' => $line->quantity,
                    'delivered_quantity' => 0,
                    'unit_price' => $line->unit_price,
                    'discount_rate' => $line->discount_rate ?? $line->discount_percent ?? 0,
                    'tax_rate' => $line->tax_rate,
                    'line_total_excl_tax' => $line->line_total_excl_tax ?? $line->total_excl_tax,
                    'line_tax' => $line->line_tax ?? $line->total_tax,
                    'line_total_incl_tax' => $line->line_total_incl_tax ?? $line->total_incl_tax,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $created = DB::table('sales_orders')->where('id', $orderId)->first();

            return response()->json(['data' => $created], 201);
        });
    }

    public function validate(Request $request, string $id): JsonResponse
    {
        return $this->changeStatus($request, $id, OrderStatus::Validated);
    }

    public function cancel(Request $request, string $id): JsonResponse
    {
        $request->validate(['reason' => ['nullable', 'string', 'max:255']]);

        return $this->changeStatus($request, $id, OrderStatus::Cancelled, $request->input('reason'));
    }

    private function changeStatus(Request $request, string $id, OrderStatus $to, ?string $reason = null): JsonResponse
    {
        $org = $this->orgId($request);

        return DB::transaction(function () use ($org, $id, $to, $reason) {
            $order = DB::table('sales_orders')
                ->where('organization_id', $org)
                ->where('id', $id)
                ->lockForUpdate()
                ->first() ?? throw SalesException::notFound();

            $from = OrderStatus::from($order->status);
            $result = OrderTransitionService::transition($from, $to);

            // Rejeu : déjà dans l'état demandé, on ne change rien.
            if ($result === null) {
                return response()->json(['data' => $order]);
            }

            $update = ['status' => $to->value, 'updated_at' => now()];
            if ($to === OrderStatus::Validated) {
                $update['validated_at'] = now();
            }
            if ($to === OrderStatus::Cancelled) {
                $update['cancelled_at'] = now();
                $update['cancel_reason'] = $reason;
            }

            DB::table('sales_orders')->where('id', $id)->update($update);

            $updated = DB::table('sales_orders')->where('id', $id)->first();

            return response()->json(['data' => $updated]);
        });
    }
    // === Vues web ===

    public function webIndex(Request $request)
    {
        $org = $this->orgId($request);
        $orders = DB::table('sales_orders')
            ->where('organization_id', $org)
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->orderByDesc('created_at')
            ->limit(50)
            ->get();

        return view('sales::orders.index', [
            'orders' => $orders,
            'filters' => ['status' => $request->query('status')],
        ]);
    }

    public function webShow(Request $request, string $id)
    {
        $order = DB::table('sales_orders')
            ->where('organization_id', $this->orgId($request))
            ->where('id', $id)
            ->first() ?? abort(404);

        $order->lines = DB::table('sales_order_lines')
            ->where('organization_id', $order->organization_id)
            ->where('order_id', $order->id)
            ->orderBy('position')
            ->get();

        return view('sales::orders.show', ['order' => $order]);
    }

    public function webValidate(Request $request, string $id)
    {
        $this->changeStatus($request, $id, OrderStatus::Validated);

        return redirect()->route('sales.orders.show', $id)->with('status', 'Commande validée.');
    }

    public function webCancel(Request $request, string $id)
    {
        $request->validate(['reason' => ['nullable', 'string', 'max:255']]);
        $this->changeStatus($request, $id, OrderStatus::Cancelled, $request->input('reason'));

        return redirect()->route('sales.orders.show', $id)->with('status', 'Commande annulée.');
    }
    public function webIndex(Request $request)
    {
        $org = $this->orgId($request);
        $orders = DB::table('sales_orders')
            ->where('organization_id', $org)
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->orderByDesc('created_at')->limit(50)->get();
        return view('sales::orders.index', ['orders' => $orders, 'filters' => ['status' => $request->query('status')]]);
    }

    public function webShow(Request $request, string $id)
    {
        $order = DB::table('sales_orders')->where('organization_id', $this->orgId($request))->where('id', $id)->first() ?? abort(404);
        $order->lines = DB::table('sales_order_lines')->where('organization_id', $order->organization_id)->where('order_id', $order->id)->orderBy('position')->get();
        return view('sales::orders.show', ['order' => $order]);
    }

    public function webValidate(Request $request, string $id)
    {
        $this->changeStatus($request, $id, OrderStatus::Validated);
        return redirect()->route('sales.orders.show', $id)->with('status', 'Commande validée.');
    }

    public function webCancel(Request $request, string $id)
    {
        $request->validate(['reason' => ['nullable', 'string', 'max:255']]);
        $this->changeStatus($request, $id, OrderStatus::Cancelled, $request->input('reason'));
        return redirect()->route('sales.orders.show', $id)->with('status', 'Commande annulée.');
    }
}
