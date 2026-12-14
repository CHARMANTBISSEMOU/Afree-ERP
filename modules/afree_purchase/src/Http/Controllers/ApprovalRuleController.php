<?php

declare(strict_types=1);

namespace Afree\Purchase\Http\Controllers;

use Afree\Purchase\Application\ApprovalRuleService;
use Afree\Purchase\Domain\MoneyCalculator;
use Afree\Purchase\Domain\PurchaseDomainException;
use Afree\Purchase\Http\Requests\StoreApprovalRuleRequest;
use Afree\Purchase\Http\Requests\UpdateApprovalRuleRequest;
use Afree\Purchase\Infrastructure\Models\ApprovalRule;
use Afree\Purchase\Security\PurchaseGate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Contrôleur mince pour les règles d'approbation : autorisation, validation et délégation uniquement.
 */
final class ApprovalRuleController
{
    use InteractsWithPurchaseRequests;

    public function __construct(
        private readonly ApprovalRuleService $rules,
        private readonly PurchaseGate $gate,
    ) {}

    protected function gate(): PurchaseGate
    {
        return $this->gate;
    }

    public function index(Request $request): View|JsonResponse
    {
        $this->requirePermission($request, 'purchase.approval.manage');

        $rules = $this->rules->list($this->org($request));

        if ($this->isApi($request)) {
            return response()->json([
                'data' => $rules->map(fn (ApprovalRule $r): array => $this->serializeRule($r))->all(),
            ]);
        }

        return view('purchase::approval-rules.index', ['rules' => $rules]);
    }

    public function store(StoreApprovalRuleRequest $request): JsonResponse|RedirectResponse
    {
        $this->requirePermission($request, 'purchase.approval.manage');

        try {
            $rule = $this->rules->create($this->org($request), $request->validated());
        } catch (PurchaseDomainException $e) {
            return $this->domainError($request, $e);
        }

        if ($this->isApi($request)) {
            return response()->json(['data' => $this->serializeRule($rule)], 201);
        }

        return redirect()->route('purchase.approval_rules.index');
    }

    public function update(UpdateApprovalRuleRequest $request, string $rule): JsonResponse|RedirectResponse
    {
        $this->requirePermission($request, 'purchase.approval.manage');

        try {
            $updated = $this->rules->update($this->org($request), $rule, $request->validated());
        } catch (PurchaseDomainException $e) {
            return $this->domainError($request, $e);
        }

        if ($this->isApi($request)) {
            return response()->json(['data' => $this->serializeRule($updated)]);
        }

        return redirect()->route('purchase.approval_rules.index');
    }

    /** @return array<string, mixed> */
    private function serializeRule(ApprovalRule $rule): array
    {
        return [
            'id' => $rule->id,
            'name' => $rule->name,
            'min_amount' => MoneyCalculator::format((string) $rule->min_amount, 2),
            'max_amount' => $rule->max_amount !== null ? MoneyCalculator::format((string) $rule->max_amount, 2) : null,
            'currency' => (string) $rule->currency,
            'required_approvals' => (int) $rule->required_approvals,
            'is_active' => (bool) $rule->is_active,
        ];
    }
}
