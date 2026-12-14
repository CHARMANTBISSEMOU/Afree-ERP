<?php

declare(strict_types=1);

namespace Afree\Purchase\Http\Controllers;

use Afree\Purchase\Domain\PurchaseDomainException;
use Afree\Purchase\Security\PurchaseGate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

trait InteractsWithPurchaseRequests
{
    abstract protected function gate(): PurchaseGate;

    protected function org(Request $request): string
    {
        return (string) $request->attributes->get('organization_id');
    }

    protected function isApi(Request $request): bool
    {
        return $request->routeIs('purchase.api.*') || $request->expectsJson();
    }

    protected function requirePermission(Request $request, string $permission): void
    {
        abort_unless(
            $this->gate()->allows((int) $request->user()->id, $this->org($request), $permission),
            403
        );
    }

    protected function domainError(Request $request, PurchaseDomainException $e): JsonResponse|RedirectResponse
    {
        if ($this->isApi($request)) {
            return response()->json([
                'code' => $e->errorCode,
                'message' => $e->getMessage(),
            ], $e->httpStatus);
        }

        return back()->withInput()->withErrors(['purchase' => $e->getMessage()]);
    }
}
