<?php

declare(strict_types=1);

namespace Afree\Sales\Http\Controllers;

use Afree\Base\Tenancy\OrganizationContext;
use Afree\Sales\Application\Services\OrderWorkflow;
use Afree\Sales\Contracts\Exceptions\SalesException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class OrderController
{
    public function __construct(
        private readonly OrderWorkflow $workflow,
        private readonly OrganizationContext $context,
    ) {}

    public function index(Request $request)
    {
        $orders = DB::table('sales_orders')->where('organization_id', $this->organization($request))
            ->orderByDesc('created_at')->orderBy('id')->paginate(20);

        return view('sales::orders.index', compact('orders'));
    }

    public function show(Request $request, string $orderId)
    {
        $org = $this->organization($request);
        $userId = (int) $request->user()->id;
        $order = DB::table('sales_orders')->where('organization_id', $org)->where('id', $orderId)->first();
        abort_if($order === null, 404);
        $lines = DB::table('sales_order_lines')->where('organization_id', $org)
            ->where('order_id', $orderId)->orderBy('position')->get();
        $canValidate = $order->status === 'draft' && $this->context->permits($userId, $org, 'sales.order.validate');
        $canDeliver = in_array($order->status, ['validated', 'partially_delivered'], true)
            && $this->context->permits($userId, $org, 'sales.delivery.create');

        $canCancel = in_array($order->status, ['draft', 'validated', 'partially_delivered'], true)
            && $this->context->permits($userId, $org, 'sales.order.cancel');

        $sourceQuote = $order->quote_id && $this->context->permits($userId, $org, 'sales.quote.read')
            ? DB::table('sales_quotes')->where('organization_id', $org)->where('id', $order->quote_id)->first(['id', 'number'])
            : null;
        $deliveries = in_array($order->status, ['partially_delivered', 'delivered', 'cancelled'], true)
            ? DB::table('sales_delivery_notes')->where('organization_id', $org)->where('order_id', $orderId)
                ->orderByDesc('delivered_at')->orderByDesc('created_at')->orderBy('id')
                ->limit(10)->get(['id', 'delivery_number'])
            : collect();

        return view('sales::orders.show', compact('order', 'lines', 'canValidate', 'canDeliver', 'canCancel', 'sourceQuote', 'deliveries'));
    }

    public function fromQuote(Request $request, string $quoteId)
    {
        try {
            $id = $this->workflow->fromQuote($this->organization($request), $quoteId);
        } catch (SalesException $e) {
            abort_if($e->errorCode === 'sales.not_found', 404);
            return back()->withErrors(['commande' => $e->getMessage()]);
        }

        return redirect()->route('sales.orders.show', $id)->with('success', 'La commande est prête à être validée.');
    }

    public function validateOrder(Request $request, string $orderId)
    {
        try {
            $this->workflow->validate($this->organization($request), $orderId, (int) $request->user()->id);
        } catch (SalesException $e) {
            abort_if($e->errorCode === 'sales.not_found', 404);
            return redirect()->route('sales.orders.show', $orderId)->withErrors(['commande' => $e->getMessage()]);
        }

        return redirect()->route('sales.orders.show', $orderId)->with('success', 'Commande validée.');
    }

    public function cancelOrder(Request $request, string $orderId)
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);

        try {
            $this->workflow->cancel($this->organization($request), $orderId, $data['reason'] ?? null);
        } catch (SalesException $e) {
            abort_if($e->errorCode === 'sales.not_found', 404);
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], 409);
            }

            return redirect()->route('sales.orders.show', $orderId)->withErrors(['commande' => $e->getMessage()]);
        }

        if ($request->expectsJson()) {
            return response()->json(['data' => ['id' => $orderId, 'status' => 'cancelled']]);
        }

        return redirect()->route('sales.orders.show', $orderId)->with('success', 'Commande annulée.');
    }

    private function organization(Request $request): string
    {
        $org = $request->attributes->get('organization_id');
        abort_unless(is_string($org), 403);

        return $org;
    }
}
