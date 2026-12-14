<?php

declare(strict_types=1);

namespace Afree\Purchase\Http\Controllers;

use Afree\Purchase\Application\ReorderSuggestions;
use Afree\Purchase\Domain\PurchaseDomainException;
use Afree\Purchase\Security\PurchaseGate;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ReorderSuggestionController
{
    use InteractsWithPurchaseRequests;

    public function __construct(private readonly PurchaseGate $gate) {}

    protected function gate(): PurchaseGate
    {
        return $this->gate;
    }

    public function index(Request $request, ReorderSuggestions $suggestions): Response
    {
        $this->requirePermission($request, 'purchase.order.read');
        $filters = $request->validate(['warehouse_id' => ['nullable', 'uuid']]);

        try {
            $result = $suggestions->forOrganization($this->org($request), $filters['warehouse_id'] ?? null);
        } catch (PurchaseDomainException $error) {
            if ($this->isApi($request)) {
                return $this->domainError($request, $error);
            }

            return response()->view('purchase::reorder.index', ['unavailable' => $error->getMessage()], $error->httpStatus);
        }

        return $this->isApi($request)
            ? response()->json(['data' => $result['data']])
            : response()->view('purchase::reorder.index', $result);
    }
}
