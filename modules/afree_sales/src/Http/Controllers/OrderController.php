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

        return view('sales::orders.show', compact('order', 'lines', 'canValidate', 'canDeliver'));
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

    private function organization(Request $request): string
    {
        $org = $request->attributes->get('organization_id');
        abort_unless(is_string($org), 403);

        return $org;
    }
}
