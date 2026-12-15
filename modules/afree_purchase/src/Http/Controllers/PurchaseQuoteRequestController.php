<?php

declare(strict_types=1);

namespace Afree\Purchase\Http\Controllers;

use Afree\Catalog\Contracts\Services\ProductQuery;
use Afree\Partners\Contracts\Services\PartnerSearch;
use Afree\Purchase\Application\PurchaseQuoteRequests;
use Afree\Purchase\Domain\PurchaseDomainException;
use Afree\Purchase\Security\PurchaseGate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class PurchaseQuoteRequestController
{
    use InteractsWithPurchaseRequests;

    public function __construct(private readonly PurchaseGate $gate, private readonly PurchaseQuoteRequests $quotes) {}

    protected function gate(): PurchaseGate
    {
        return $this->gate;
    }

    public function index(Request $request): View|JsonResponse
    {
        $this->requirePermission($request, 'purchase.order.read');
        $quotes = $this->quotes->list($this->org($request));

        return $this->isApi($request)
            ? response()->json($quotes)
            : view('purchase::quotes.index', ['quotes' => $quotes, 'canCreate' => $this->canCreate($request)]);
    }

    public function create(Request $request, PartnerSearch $partners, ProductQuery $products): View
    {
        $this->requireWritePermissions($request);
        $filters = $request->validate(['supplier_search' => 'nullable|string|max:100', 'product_search' => 'nullable|string|max:100']);
        $org = $this->org($request);

        return view('purchase::quotes.create', [
            'suppliers' => $partners->search($org, $filters['supplier_search'] ?? '', 'supplier', 100),
            'products' => array_filter($products->searchActive($org, $filters['product_search'] ?? '', 100),
                static fn ($product): bool => $product->isStockable()),
        ]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $this->requireWritePermissions($request);
        $data = $request->validate([
            'title' => 'required|string|max:150',
            'currency' => ['required', 'regex:/^[A-Za-z]{3}$/D'],
            'supplier_ids' => 'required|list|min:1|max:20',
            'supplier_ids.*' => 'required|uuid|distinct:ignore_case',
            'lines' => 'required|list|min:1|max:30',
            'lines.*' => 'required|array:product_id,quantity',
            'lines.*.product_id' => 'required|uuid|distinct:ignore_case',
            'lines.*.quantity' => ['required', 'string', 'regex:/^\d{1,11}([.,]\d{1,3})?$/D'],
        ]);

        try {
            $quote = $this->quotes->create($this->org($request), $data, (int) $request->user()->id);
        } catch (PurchaseDomainException $error) {
            return $this->domainError($request, $error);
        }

        return $this->isApi($request)
            ? response()->json(['data' => $quote], 201)
            : redirect()->route('purchase.quotes.show', $quote->id);
    }

    public function show(Request $request, string $quote): View|JsonResponse|RedirectResponse
    {
        $this->requirePermission($request, 'purchase.order.read');
        try {
            $record = $this->quotes->find($this->org($request), $quote);
        } catch (PurchaseDomainException $error) {
            if (! $this->isApi($request)) {
                abort($error->httpStatus);
            }

            return $this->domainError($request, $error);
        }

        return $this->isApi($request)
            ? response()->json(['data' => $record])
            : view('purchase::quotes.show', ['quote' => $record, 'canCreate' => $this->canCreate($request)]);
    }

    public function offer(Request $request, string $quote, string $supplier): JsonResponse|RedirectResponse
    {
        $this->requireWritePermissions($request);
        $data = $request->validate([
            'supplier_reference' => 'nullable|string|max:150',
            'lines' => 'required|list|min:1|max:30',
            'lines.*' => 'required|array:product_id,unit_price,tax_rate',
            'lines.*.product_id' => 'required|uuid|distinct:ignore_case',
            'lines.*.unit_price' => ['required', 'string', 'regex:/^\d{1,12}([.,]\d{1,2})?$/D'],
            'lines.*.tax_rate' => ['nullable', 'string', 'regex:/^\d{1,3}([.,]\d{1,4})?$/D'],
        ]);

        try {
            $record = $this->quotes->recordOffer($this->org($request), $quote, $supplier, $data, (int) $request->user()->id);
        } catch (PurchaseDomainException $error) {
            return $this->domainError($request, $error);
        }

        return $this->isApi($request)
            ? response()->json(['data' => $record])
            : redirect()->route('purchase.quotes.show', $quote);
    }

    public function convert(Request $request, string $quote, string $supplier): JsonResponse|RedirectResponse
    {
        $this->requireWritePermissions($request);

        try {
            $result = $this->quotes->convert($this->org($request), $quote, $supplier, (int) $request->user()->id);
        } catch (PurchaseDomainException $error) {
            return $this->domainError($request, $error);
        }

        return $this->isApi($request)
            ? response()->json($result, $result['replayed'] ? 200 : 201)
            : redirect()->route('purchase.orders.show', $result['order_id']);
    }

    private function canCreate(Request $request): bool
    {
        return $this->gate->allows((int) $request->user()->id, $this->org($request), 'purchase.order.create');
    }

    private function requireWritePermissions(Request $request): void
    {
        $this->requirePermission($request, 'purchase.order.read');
        $this->requirePermission($request, 'purchase.order.create');
    }
}
